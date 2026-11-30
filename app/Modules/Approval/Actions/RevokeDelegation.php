<?php

namespace App\Modules\Approval\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Delegator mencabut delegasinya (APR.delegate); berlaku pada keputusan berikutnya. */
class RevokeDelegation
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, ApprovalDelegation $delegation, string $key): ?ApprovalDelegation
    {
        Gate::forUser($actor)->authorize('APR.delegate');

        if ($delegation->delegator_id !== $actor->id) {
            throw new AuthorizationException(__('apr::apr.errors.not_delegator'));
        }

        $result = null;

        $this->once($key, function () use ($actor, $delegation, &$result) {
            $locked = ApprovalDelegation::query()->lockForUpdate()->findOrFail($delegation->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['delegation' => __('apr::apr.errors.delegation_not_active')]);
            }

            $locked->update(['status' => 'revoked', 'revoked_at' => now()]);
            $this->audit->record('approval.delegation.revoked', actor: $actor, object: $locked, critical: true, metadata: ['delegate_id' => $locked->delegate_id]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
