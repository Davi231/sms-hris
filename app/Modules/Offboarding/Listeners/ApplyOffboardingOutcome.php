<?php

namespace App\Modules\Offboarding\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Offboarding\AccessRevocation;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Offboarding\OffboardingChecklist;
use App\Support\Audit\AuditLogger;

class ApplyOffboardingOutcome
{
    public function __construct(private readonly OffboardingChecklist $checklist, private readonly AccessRevocation $revocation, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->subject($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $case = $this->subject($event->request);

        if ($case === null) {
            return;
        }

        $status = ['approved' => 'clearance', 'rejected' => 'rejected', 'cancelled' => 'cancelled'][$event->outcome] ?? 'returned';
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $case->update(['status' => $status, 'decision_note' => $note === null ? null : mb_substr($note, 0, 500)]
            + ($status === 'clearance' ? ['approved_by' => $event->request->finalized_by, 'approved_at' => now()] : [])
            + (in_array($status, ['rejected', 'cancelled'], true) ? ['open_key' => null] : []));
        $this->audit->record('offboarding.case.'.($status === 'clearance' ? 'approved' : $status), actor: $event->request->finalized_by, object: $case, critical: true);

        if ($status === 'clearance') {
            $this->checklist->sync($case);
            $this->revocation->apply($case, $event->request->finalized_by); // tanggal yang sudah lewat langsung berlaku
        }
    }

    private function subject(ApprovalRequest $approval): ?OffboardingCase
    {
        return $approval->subject_type === OffboardingCase::class ? OffboardingCase::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
