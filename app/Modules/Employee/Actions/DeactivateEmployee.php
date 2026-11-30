<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeReferences;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Active -> Inactive dengan alasan. Ditolak selama masih dirujuk modul lain (penempatan aktif); tidak ada hapus. Permintaan perubahan yang terbuka ikut dibatalkan statusnya. */
class DeactivateEmployee
{
    use Idempotent;

    public function __construct(private readonly EmployeeReferences $references, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, string $reason, string $idempotencyKey): ?Employee
    {
        Gate::forUser($actor)->authorize('EMP.update', $employee);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('emp::emp.errors.reason_required')]);
        }

        $result = null;

        $this->once('emp.deactivate.'.$idempotencyKey, function () use ($actor, $employee, $reason, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.not_active')]);
            }

            if ($this->references->count($locked->id, BusinessDate::now()) > 0) {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.still_referenced')]);
            }

            $locked->update(['status' => 'inactive', 'deactivated_at' => now(), 'deactivation_reason' => mb_substr(trim($reason), 0, 500)]);
            EmployeeChange::query()->where('employee_id', $locked->id)->whereIn('status', ['draft', 'returned'])->update(['status' => 'cancelled']);
            $this->audit->record('employee.deactivated', actor: $actor, object: $locked, critical: true, metadata: ['number' => $locked->employee_number]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
