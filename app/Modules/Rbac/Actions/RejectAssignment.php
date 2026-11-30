<?php

namespace App\Modules\Rbac\Actions;

use App\Models\User;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Penolakan grant kritis (dengan alasan). Aturan pelaku sama dengan persetujuan. */
class RejectAssignment
{
    use Idempotent;

    public function __construct(private readonly AccessEvaluator $evaluator, private readonly AuditLogger $audit, private readonly ApprovalEngine $approvals) {}

    public function handle(User $actor, RoleAssignment $assignment, string $reason, string $key): ?RoleAssignment
    {
        Gate::forUser($actor)->authorize('RBAC.approve');

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('rbac::rbac.errors.reason_required')]);
        }

        $result = null;

        $this->once($key, function () use ($actor, $assignment, $reason, &$result) {
            $locked = RoleAssignment::query()->lockForUpdate()->with(['scopes', 'role'])->findOrFail($assignment->id);

            if ($locked->status !== 'pending_approval') {
                throw ValidationException::withMessages(['assignment' => __('rbac::rbac.errors.not_pending')]);
            }

            $this->approvals->approve($locked, $actor);

            if (ApproveAssignment::scopeOutsideAuthority($this->evaluator, $actor, $locked)) {
                throw new AuthorizationException(__('rbac::rbac.errors.grant_denied'));
            }

            $locked->update(['status' => 'rejected', 'approved_by' => $actor->id, 'approved_at' => now()]);
            $this->audit->record('rbac.assignment.rejected', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason, 'role' => $locked->role->key]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
