<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-EMP: Draft -> Validated bila data wajib lengkap (nama, NIK, tanggal lahir, tanggal bergabung, hubungan kerja) dan NIK masih unik. */
class ValidateEmployee
{
    use Idempotent;

    public function __construct(private readonly EmployeeRules $rules, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, string $idempotencyKey): ?Employee
    {
        Gate::forUser($actor)->authorize('EMP.update', $employee);

        $result = null;

        $this->once('emp.validate.'.$idempotencyKey, function () use ($actor, $employee, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.not_draft')]);
            }

            if ($missing = $this->rules->missingForValidation($locked)) {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.incomplete', ['fields' => implode(', ', array_map(fn ($f) => __('emp::emp.fields.'.$f), $missing))])]);
            }

            $locked->update(['status' => 'validated']);
            $this->audit->record('employee.validated', actor: $actor, object: $locked, critical: true, metadata: ['number' => $locked->employee_number]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
