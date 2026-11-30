<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-RBAC: -> Revoked. Role tidak dihapus (aturan 9); semua pemegang kehilangan hak seketika. */
class RevokeRole
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Role $role, string $reason, string $key): ?Role
    {
        Gate::forUser($actor)->authorize('RBAC.revoke');

        $result = null;

        $this->once($key, function () use ($actor, $role, $reason, &$result) {
            $locked = Role::query()->lockForUpdate()->findOrFail($role->id);

            if ($locked->revoked_at !== null) {
                throw ValidationException::withMessages(['role' => __('rbac::rbac.errors.already_revoked')]);
            }

            $locked->update(['revoked_at' => now()]);
            AccessChange::apply(AccessChange::holders($locked));
            $this->audit->record('rbac.role.revoked', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
