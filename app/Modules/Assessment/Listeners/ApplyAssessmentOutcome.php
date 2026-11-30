<?php

namespace App\Modules\Assessment\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\Assessment;
use App\Support\Audit\AuditLogger;

/** Reviewed -> Final. Skor tidak mengubah status kandidat: keputusan tetap di ATS oleh manusia (ASM-004). */
class ApplyAssessmentOutcome
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->assessment($event->request)?->update(['status' => 'submitted']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $assessment = $this->assessment($event->request);

        if ($assessment === null) {
            return;
        }

        if ($event->outcome === 'approved' && $assessment->evaluator_id === $event->request->finalized_by) {
            AsmRules::fail('assessment', 'own');
        }

        $status = $event->outcome === 'approved' ? 'final' : 'returned';
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');
        $assessment->update(['status' => $status, 'decision_note' => $note === null ? null : mb_substr($note, 0, 500), 'decided_by' => $event->request->finalized_by, 'decided_at' => now()]);
        $this->audit->record('assessment.result.'.$status, actor: $event->request->finalized_by, object: $assessment, critical: true);
    }

    private function assessment(ApprovalRequest $approval): ?Assessment
    {
        return $approval->subject_type === Assessment::class ? Assessment::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
