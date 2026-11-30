<?php

namespace App\Modules\Work\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Form\AnswerValidator;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\ReportAccess;
use App\Modules\Work\WorkRules;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Validation\ValidationException;

/** WRK-003: kirim draf. Field wajib dan jumlah foto diperiksa penuh; revisi pertama juga harus masih dalam jendela tanggal. */
class SubmitWorkReport
{
    use Idempotent;

    public function __construct(
        private readonly ReportAccess $access, private readonly WorkRules $rules, private readonly AnswerValidator $validator, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, WorkReport $report, string $idempotencyKey, ?string $expectedVersion = null): ?WorkReport
    {
        $this->access->authorizeOwn($actor);

        $result = null;

        $this->once('wrk.submit.'.$idempotencyKey, function () use ($actor, $report, $idempotencyKey, $expectedVersion, &$result) {
            $employee = $this->access->lockEmployee($actor);
            $current = WorkReport::query()->where('employee_id', $employee->id)->lockForUpdate()->findOrFail($report->id);
            RecordVersion::assert($expectedVersion, $current, $current->current());

            if (! in_array($current->status(), WorkReport::EDITABLE, true)) {
                WorkRules::fail('report', 'not_editable');
            }

            // Yang dikembalikan harus direvisi dulu (simpan), bukan dikirim ulang apa adanya.
            $version = $current->current();

            if ($version->status !== 'draft') {
                WorkRules::fail('report', 'revise_first');
            }

            if ($version->revision === 1) {
                $this->rules->assertWindow(Assignment::query()->with('site')->findOrFail($current->assignment_id), $current->work_date->toDateString());
            }

            $counts = $version->photos->countBy('field_key')->all();
            $errors = $this->validator->validate($current->templateVersion->fields, $version->answers, $counts, true)['errors'];

            if ($errors !== []) {
                throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn (string $message, string $key) => ['answers.'.$key => $message])->all());
            }

            $version->update(['status' => 'submitted', 'submitted_at' => now()]);
            $current->update(['submitted_at' => now(), 'decided_by' => null, 'decided_at' => null, 'decision_note' => null, 'last_edited_by' => $actor->getKey()]);
            $label = $current->number().' · '.$current->template->code.' · '.$current->work_date->toDateString();
            $this->engine->submit($current, 'wrk.report', $actor, $label, 'wrk.engine.'.$idempotencyKey);
            $this->audit->record('work.report.submitted', actor: $actor, object: $current, critical: true, version: $current->revision, metadata: ['photos' => array_sum($counts)]);

            $result = $current->fresh();
        });

        return $result;
    }
}
