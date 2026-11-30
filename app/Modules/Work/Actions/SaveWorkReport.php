<?php

namespace App\Modules\Work\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\AnswerValidator;
use App\Modules\Form\FormResolver;
use App\Modules\Shift\ShiftRules;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\ReportAccess;
use App\Modules\Work\WorkRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;

/**
 * WRK-001/003: simpan draf (buat baru, ubah, atau mulai revisi sesudah dikembalikan). Draf hanya memeriksa isian yang ada: isian yang tidak sah
 * tidak disimpan (nilai sebelumnya dipertahankan) dan dilaporkan kembali, sehingga isian lain tidak hilang.
 */
class SaveWorkReport
{
    use Idempotent;

    public function __construct(
        private readonly ReportAccess $access, private readonly WorkRules $rules, private readonly FormResolver $resolver, private readonly AnswerValidator $validator, private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{template_id?: mixed, work_date?: ?string, answers?: array<string, mixed>}  $data
     * @return array{report: WorkReport, errors: array<string, string>}|null null bila kunci sudah dipakai
     */
    public function handle(User $actor, ?WorkReport $report, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?array
    {
        $this->access->authorizeOwn($actor);

        $result = null;

        $this->once('wrk.save.'.$idempotencyKey, function () use ($actor, $report, $data, $expectedVersion, &$result) {
            $employee = $this->access->lockEmployee($actor);

            if ($report !== null) {
                $current = WorkReport::query()->where('employee_id', $employee->id)->lockForUpdate()->findOrFail($report->id);
                RecordVersion::assert($expectedVersion, $current, $current->current());

                if (! in_array($current->status(), WorkReport::EDITABLE, true)) {
                    WorkRules::fail('report', 'not_editable');
                }
            } else {
                $current = $this->create($actor, $employee->id, $data);
            }

            $version = WorkRules::draftRevision($current);
            $checked = $this->validator->validate($current->templateVersion->fields, (array) ($data['answers'] ?? []), [], false);
            // Isian yang tidak sah mempertahankan nilai draf sebelumnya.
            $kept = array_intersect_key($version->answers, $checked['errors']);
            $version->update(['answers' => $checked['values'] + $kept]);
            $current->update(['last_edited_by' => $actor->getKey(), 'status' => 'draft']);
            $this->audit->record('work.report.saved', actor: $actor, object: $current, version: $current->revision, metadata: ['fields' => array_keys($checked['values'])]);

            $result = ['report' => $current->fresh(), 'errors' => $checked['errors']];
        });

        return $result;
    }

    /** @param array<string, mixed> $data */
    private function create(User $actor, int $employeeId, array $data): WorkReport
    {
        $date = ShiftRules::date($data['work_date'] ?? null, 'work_date');
        $templateId = (int) ($data['template_id'] ?? 0);
        $employee = Employee::query()->findOrFail($employeeId);
        $applicable = $this->resolver->for($employee, $date)->first(fn (array $row) => $row['template']->id === $templateId) ?? WorkRules::fail('template_id', 'template');
        $placements = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employeeId)->covering($date)->with(['project', 'site'])->orderBy('id')->get();
        $assignment = $applicable['assignment'];
        // Penempatan yang membuat template itu berlaku (proyek atau layanannya); selain itu penempatan pertama pada tanggal itu.
        $placement = $placements->first(fn (Assignment $p) => $p->project_id === $assignment->project_id || ($assignment->service_type_id !== null && $p->project->service_type_id === $assignment->service_type_id))
            ?? $placements->first() ?? WorkRules::fail('work_date', 'no_placement');
        $this->rules->assertWindow($placement, $date);

        $existing = WorkReport::query()->where('employee_id', $employeeId)->where('template_id', $templateId)->whereDate('work_date', $date)->where('status', '!=', 'rejected')->first();

        if ($existing !== null) {
            WorkRules::fail('work_date', 'duplicate', ['number' => $existing->number()]);
        }

        $report = WorkReport::create(['employee_id' => $employeeId, 'assignment_id' => $placement->id, 'project_id' => $placement->project_id, 'site_id' => $placement->site_id,
            'template_id' => $templateId, 'template_version_id' => $applicable['version']->id, 'work_date' => $date, 'status' => 'draft', 'revision' => 1,
            'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
        $report->versions()->create(['revision' => 1, 'answers' => [], 'status' => 'draft']);

        return $report;
    }
}
