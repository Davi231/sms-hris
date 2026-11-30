<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Employee\Models\EmployeeEmployment;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Hubungan kerja baru (unit + jabatan) mulai tanggal efektif, TANPA mengganti ID employee. Versi lama tetap sebagai histori. Tanggal tidak
 * boleh di masa lalu dan tidak boleh sama dengan versi lain. Penempatan site/proyek dan mutasi lintas penempatan adalah ASN.
 */
class ChangeEmployment
{
    use Idempotent;

    public function __construct(private readonly EmployeeRules $rules, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, int $unitId, int $positionId, string $effectiveFrom, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?EmployeeEmployment
    {
        Gate::forUser($actor)->authorize('EMP.update', $employee);

        try {
            $from = Carbon::parse($effectiveFrom)->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages(['effective_from' => __('emp::emp.errors.date')]);
        }

        // Pemegang scope unit tidak boleh memindahkan employee ke unit di luar scope-nya.
        Gate::forUser($actor)->authorize('EMP.update', new SimulatedResource(['unit' => [$unitId]], $actor->getKey(), 'draft'));

        $result = null;

        $this->once('emp.employment.'.$idempotencyKey, function () use ($actor, $employee, $unitId, $positionId, $from, $reason, $expectedVersion, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            RecordVersion::assert($expectedVersion, EmployeeEmployment::query()->where('employee_id', $locked->id)->get());

            if ($locked->status === 'inactive') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.inactive')]);
            }

            if ($from->toDateString() < BusinessDate::today()) {
                throw ValidationException::withMessages(['effective_from' => __('emp::emp.errors.date_past')]);
            }

            $versions = EmployeeEmployment::query()->where('employee_id', $locked->id)->get();

            if ($versions->contains(fn ($v) => $v->effective_from->toDateString() === $from->toDateString())) {
                throw ValidationException::withMessages(['effective_from' => __('emp::emp.errors.date_conflict')]);
            }

            $this->rules->assertEmployment($unitId, $positionId, $from);

            $row = EmployeeEmployment::create([
                'employee_id' => $locked->id, 'version' => (int) $versions->max('version') + 1, 'unit_id' => $unitId, 'position_id' => $positionId,
                'effective_from' => $from->toDateString(), 'reason' => $reason ? mb_substr(trim($reason), 0, 500) : null, 'created_by' => $actor->getKey(),
            ]);

            EmployeeChange::create(['employee_id' => $locked->id, 'kind' => 'employment', 'status' => 'applied', 'fields' => ['unit_id', 'position_id'],
                'summary' => ['unit_id' => $unitId, 'position_id' => $positionId, 'effective_from' => $from->toDateString()], 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('employee.employment.changed', actor: $actor, object: $locked, critical: true, version: $row->version,
                metadata: ['unit' => $unitId, 'position' => $positionId, 'effective_from' => $from->toDateString()]);

            $result = $row;
        });

        return $result;
    }
}
