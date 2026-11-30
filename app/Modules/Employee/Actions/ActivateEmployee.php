<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-EMP: Validated -> Active. Mulai saat ini field sensitif hanya berubah lewat approval. */
class ActivateEmployee
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, string $idempotencyKey): ?Employee
    {
        Gate::forUser($actor)->authorize('EMP.update', $employee);

        $result = null;

        $this->once('emp.activate.'.$idempotencyKey, function () use ($actor, $employee, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->status !== 'validated') {
                throw ValidationException::withMessages(['employee' => __('emp::emp.errors.not_validated')]);
            }

            $locked->update(['status' => 'active', 'activated_at' => now()]);
            $this->audit->record('employee.activated', actor: $actor, object: $locked, critical: true, metadata: ['number' => $locked->employee_number]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
