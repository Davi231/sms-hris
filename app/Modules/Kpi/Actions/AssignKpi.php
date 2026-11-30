<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concerns\LockRows;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/**
 * KPI-002: menetapkan template dan target satu bulan untuk satu atau banyak karyawan; semuanya atau tidak sama sekali. Versi template dipin.
 * Satu penilaian per karyawan per bulan.
 */
class AssignKpi
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public const MAX_EMPLOYEES = 200; // pagar teknis

    /**
     * @param  array{template_id?: mixed, period?: mixed, effective_from?: mixed, employee_ids?: mixed, targets?: mixed}  $data  targets: indicator_id => nilai
     * @return KpiAssessment|null penilaian pertama yang dibuat; null bila kunci idempotensi sudah dipakai
     */
    public function handle(User $actor, array $data, string $idempotencyKey): ?KpiAssessment
    {
        Gate::forUser($actor)->authorize('KPI.assign');

        $result = null;

        $this->once('kpi.assign.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            $period = KpiRules::period($data['period'] ?? null);
            $template = $this->lockTemplate((int) ($data['template_id'] ?? 0));
            $version = $template->status === 'active' ? $template->activeVersion() : null;

            if ($version === null) {
                KpiRules::fail('template_id', 'template_inactive');
            }

            $ids = collect(is_array($data['employee_ids'] ?? null) ? $data['employee_ids'] : [])->map(fn ($id) => (int) $id)->unique()->values();

            if ($ids->isEmpty() || $ids->count() > self::MAX_EMPLOYEES) {
                KpiRules::fail('employee_ids', 'employees', ['max' => self::MAX_EMPLOYEES]);
            }

            $employees = LockRows::byKey(Employee::query()->whereKey($ids));

            if ($employees->count() !== $ids->count()) {
                abort(404);
            }

            $effective = ShiftRules::date($data['effective_from'] ?? null ?: $period['start'], 'effective_from');

            if ($effective > $period['end']) {
                KpiRules::fail('effective_from', 'effective_after_period');
            }

            $targets = [];

            foreach ($version->indicators as $indicator) {
                $targets[$indicator->id] = KpiRules::number($data['targets'][$indicator->id] ?? null, 'targets.'.$indicator->id);
            }

            // Diperiksa per karyawan menurut penempatannya pada periode itu, sebelum menyebut siapa pun yang sudah punya penilaian.
            $placements = [];

            foreach ($employees as $employee) {
                $placements[$employee->id] = $this->access->placement($employee, $period['start'], $period['end']);
                Gate::forUser($actor)->authorize('KPI.assign', $this->access->subject($employee, $placements[$employee->id]));
                $this->access->refuseOwn($actor, $employee);
            }

            $taken = KpiAssessment::query()->whereIn('employee_id', $ids)->where('period', $period['period'])->where('status', '!=', 'cancelled')->pluck('employee_id');

            if ($taken->isNotEmpty()) {
                KpiRules::fail('employee_ids', 'already_assigned', ['names' => $employees->whereIn('id', $taken)->pluck('full_name')->implode(', ')]);
            }

            foreach ($employees as $employee) {
                $placement = $placements[$employee->id];

                try {
                    $assessment = KpiAssessment::create(['employee_id' => $employee->id, 'assignment_id' => $placement?->id, 'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id,
                        'template_id' => $template->id, 'template_version_id' => $version->id, 'period' => $period['period'], 'period_start' => $period['start'], 'period_end' => $period['end'],
                        'status' => 'assigned', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
                } catch (UniqueConstraintViolationException) {
                    KpiRules::fail('employee_ids', 'already_assigned', ['names' => $employee->full_name]);
                }

                foreach ($targets as $indicatorId => $value) {
                    $assessment->targets()->create(['indicator_id' => $indicatorId, 'version' => 1, 'value' => $value, 'effective_from' => $effective, 'created_by' => $actor->getKey()]);
                }

                $this->audit->record('kpi.assessment.assigned', actor: $actor, object: $assessment, critical: true,
                    metadata: ['employee_id' => $employee->id, 'period' => $period['period'], 'template' => $template->code, 'version' => $version->version, 'targets' => $targets, 'effective_from' => $effective]);
                $result ??= $assessment->fresh();
            }
        });

        return $result;
    }
}
