<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeCoverage;
use App\Support\Scope\ScopeType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Persetujuan hak kritis oleh orang kedua. Pemberi tidak boleh menyetujui grant-nya sendiri,
 * penerima tidak boleh menyetujui hak untuk dirinya, dan penyetuju harus mencakup scope grant itu.
 * Dua penyetuju bersamaan: baris dikunci; yang kedua mendapat konflik (satu keputusan saja).
 */
class ApproveAssignment
{
    use Idempotent;

    public function __construct(private readonly AccessEvaluator $evaluator, private readonly AuditLogger $audit, private readonly ApprovalEngine $approvals) {}

    public function handle(User $actor, RoleAssignment $assignment, string $key): ?RoleAssignment
    {
        Gate::forUser($actor)->authorize('RBAC.approve');

        $result = null;

        $this->once($key, function () use ($actor, $assignment, &$result) {
            $locked = RoleAssignment::query()->lockForUpdate()->with(['scopes', 'role'])->findOrFail($assignment->id);

            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages(['assignment' => __('rbac::rbac.errors.not_pending')]);
            }

            $this->approvals->approve($locked, $actor); // pemberi != penyetuju

            if ($locked->user_id === $actor->id || self::scopeOutsideAuthority($this->evaluator, $actor, $locked)) {
                $this->audit->record('rbac.grant.denied', actor: $actor, object: $locked, result: 'denied', metadata: ['reason' => 'approval_not_allowed']);

                throw new AuthorizationException(__('rbac::rbac.errors.grant_denied'));
            }

            $locked->update(['status' => 'active', 'approved_by' => $actor->id, 'approved_at' => now()]);
            AccessChange::apply([$locked->user_id], revokeSessions: false);

            $this->audit->record('rbac.assignment.approved', actor: $actor, object: $locked, critical: true,
                metadata: ['user_id' => $locked->user_id, 'role' => $locked->role->key, 'granted_by' => $locked->granted_by]);

            $result = $locked->fresh();
        });

        return $result;
    }

    /** True bila penyetuju tidak punya penugasan RBAC.approve yang mencakup scope grant. */
    public static function scopeOutsideAuthority(AccessEvaluator $evaluator, User $actor, RoleAssignment $assignment, string $permission = 'RBAC.approve'): bool
    {
        $scopes = $assignment->scopes->map(fn ($s) => [
            'type' => ScopeType::from($s->scope_type), 'resource_type' => $s->resource_type, 'ref' => $s->scope_ref === null ? null : (int) $s->scope_ref,
        ])->all();

        return ScopeCoverage::findGrant($evaluator, $actor, $permission, $scopes) === null;
    }
}
