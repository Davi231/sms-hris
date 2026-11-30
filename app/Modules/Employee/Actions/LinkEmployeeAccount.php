<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Menautkan akun aktif (dibuat admin lewat AUTH) ke employee: satu akun satu employee. Atasan di ORG memakai akun ini. */
class LinkEmployeeAccount
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Employee $employee, User $account, string $idempotencyKey): ?Employee
    {
        Gate::forUser($actor)->authorize('EMP.update', $employee);

        $result = null;

        $this->once('emp.link.'.$idempotencyKey, function () use ($actor, $employee, $account, &$result) {
            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($locked->user_id !== null) {
                throw ValidationException::withMessages(['account' => __('emp::emp.errors.already_linked')]);
            }

            if (! $account->isActive() || Employee::query()->where('user_id', $account->id)->exists()) {
                throw ValidationException::withMessages(['account' => __('emp::emp.errors.account_unavailable')]);
            }

            $locked->update(['user_id' => $account->id]);
            $this->audit->record('employee.account.linked', actor: $actor, object: $locked, critical: true, metadata: ['user' => $account->id]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
