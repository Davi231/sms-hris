<?php

namespace App\Modules\Reimbursement\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Audit\AuditLogger;

class ApplyClaimOutcome
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->subject($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $claim = $this->subject($event->request);

        if ($claim === null) {
            return;
        }

        $status = ['approved' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled'][$event->outcome] ?? 'returned';
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $claim->update(['status' => $status, 'decision_note' => $note === null ? null : mb_substr($note, 0, 500)]
            + ($status === 'approved' ? ['approved_by' => $event->request->finalized_by, 'approved_at' => now()] : []));
        $this->audit->record('reimbursement.claim.'.$status, actor: $event->request->finalized_by, object: $claim, critical: true);
    }

    private function subject(ApprovalRequest $approval): ?ReimbursementClaim
    {
        return $approval->subject_type === ReimbursementClaim::class ? ReimbursementClaim::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
