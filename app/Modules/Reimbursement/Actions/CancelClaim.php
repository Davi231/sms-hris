<?php

namespace App\Modules\Reimbursement\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Reimbursement\ClaimRules;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Pemohon menarik klaim yang belum diputuskan. */
class CancelClaim
{
    use Idempotent;

    public function __construct(private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, ReimbursementClaim $claim, ?string $reason, string $idempotencyKey): ?ReimbursementClaim
    {
        abort_unless((int) $claim->employee->user_id === (int) $actor->getKey(), 404);
        Gate::forUser($actor)->authorize('REI.submit', $claim);
        $reason = trim((string) $reason);

        if ($reason === '') {
            ClaimRules::fail('reason', 'reason');
        }

        $result = null;

        $this->once('rei.cancel.'.$claim->id.'.'.$idempotencyKey, function () use ($actor, $claim, $reason, $idempotencyKey, &$result) {
            $row = ReimbursementClaim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($row->getAttribute('status') === 'in_review') {
                $approval = ApprovalRequest::query()->where('subject_type', ReimbursementClaim::class)->where('subject_id', $row->id)->latest('id')->firstOrFail();
                $this->engine->cancel($approval, $actor, $reason, 'rei.withdraw.'.$claim->id.'.'.$idempotencyKey);
            } elseif ($row->getAttribute('status') === 'returned') {
                $row->update(['status' => 'cancelled', 'decision_note' => mb_substr($reason, 0, 500)]);
                $this->audit->record('reimbursement.claim.cancelled', actor: $actor, object: $row, critical: true);
            } else {
                ClaimRules::fail('reason', 'status');
            }

            $result = $row->fresh();
        });

        return $result;
    }
}
