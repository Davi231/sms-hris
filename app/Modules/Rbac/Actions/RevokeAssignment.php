<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * RBAC-004: mencabut penugasan. Berlaku pada request berikutnya (permission_version) dan sesi pengguna
 * dicabut (session_epoch). Pemberi harus punya RBAC.revoke yang mencakup scope penugasan itu.
 */
class RevokeAssignment
{
    use Idempotent;

    public function __construct(private readonly AccessEvaluator $evaluator, private readonly AuditLogger $audit) {}

    public function handle(User $actor, RoleAssignment $assignment, string $reason, string $key): ?RoleAssignment
    {
        Gate::forUser($actor)->authorize('RBAC.revoke');

        $result = null;

        $this->once($key, function () use ($actor, $assignment, $reason, &$result) {
            $locked = RoleAssignment::query()->lockForUpdate()->with(['scopes', 'role'])->findOrFail($assignment->id);

            if (! in_array($locked->status, ['active', 'pending_approval'], true)) {
                throw ValidationException::withMessages(['assignment' => __('rbac::rbac.errors.already_revoked')]);
            }

            if (ApproveAssignment::scopeOutsideAuthority($this->evaluator, $actor, $locked, 'RBAC.revoke')) {
                $this->audit->record('rbac.grant.denied', actor: $actor, object: $locked, result: 'denied', metadata: ['reason' => 'revoke_outside_authority']);

                throw new AuthorizationException(__('rbac::rbac.errors.grant_denied'));
            }

            $locked->update(['status' => 'revoked', 'revoked_by' => $actor->id, 'revoked_at' => now()]);
            AccessChange::apply([$locked->user_id]);

            $this->audit->record('rbac.assignment.revoked', actor: $actor, object: $locked, critical: true,
                metadata: ['user_id' => $locked->user_id, 'role' => $locked->role->key, 'reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
