<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * WF-RBAC: Reviewed -> Active. Versi sebelumnya menjadi Superseded; semua pemegang role dievaluasi ulang
 * pada request berikutnya dan sesinya dicabut.
 */
class ActivateRoleVersion
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, RoleVersion $version, string $key): ?RoleVersion
    {
        Gate::forUser($actor)->authorize('RBAC.update');

        $result = null;

        $this->once($key, function () use ($actor, $version, &$result) {
            $locked = RoleVersion::query()->lockForUpdate()->findOrFail($version->id);
            $role = Role::query()->lockForUpdate()->findOrFail($locked->role_id);

            if ($locked->status !== 'reviewed') {
                throw ValidationException::withMessages(['version' => __('rbac::rbac.errors.not_reviewed')]);
            }

            $previous = $role->current_version_id ? RoleVersion::find($role->current_version_id) : null;
            $before = $previous?->permissionKeys() ?? [];
            $after = $locked->permissionKeys();

            $previous?->update(['status' => 'superseded']);
            $locked->update(['status' => 'active', 'activated_at' => now()]);
            $role->update(['current_version_id' => $locked->id, 'requires_mfa' => $locked->requires_mfa]);

            AccessChange::apply(AccessChange::holders($role));

            $this->audit->record('rbac.role.version.activated', actor: $actor, object: $role, critical: true, version: $locked->version, metadata: [
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
