<?php

namespace App\Modules\Billing\Listeners;

use App\Models\User;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Billing\BillingRules;
use App\Modules\Billing\Models\Invoice;
use App\Support\Audit\AuditLogger;
use App\Support\Scope\AccessEvaluator;

class ApplyInvoiceOutcome
{
    public function __construct(private readonly AuditLogger $audit, private readonly AccessEvaluator $evaluator) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->subject($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $invoice = $this->subject($event->request);

        if ($invoice === null) {
            return;
        }

        $status = ['approved' => 'approved', 'rejected' => 'void'][$event->outcome] ?? 'returned';

        if ($status === 'approved') {
            $this->assertApprovers($event->request, $invoice);
        }

        $invoice->update(['status' => $status] + ($status === 'approved' ? ['approved_by' => $event->request->finalized_by, 'approved_at' => now()] : []) + ($status === 'void' ? ['regular_key' => null] : []));
        $this->audit->record('billing.invoice.'.$status, actor: $event->request->finalized_by, object: $invoice, critical: true);
    }

    /** Semua penyetuju (juga tahap sebelumnya): bukan pembentuk invoice, dan boleh melihatnya, lewat jalur persetujuan mana pun. */
    private function assertApprovers(ApprovalRequest $approval, Invoice $invoice): void
    {
        $approvers = ApprovalDecision::query()->where('request_id', $approval->id)->where('decision', 'approve')->pluck('actor_id')->push($approval->finalized_by)->map(fn ($id) => (int) $id)->unique();

        if ($approvers->intersect($invoice->shapers())->isNotEmpty()) {
            BillingRules::fail('invoice', 'own');
        }

        if (User::query()->whereIn('id', $approvers)->get()->contains(fn (User $user) => ! $this->evaluator->simulate($user, 'BIL.view', $invoice, null, ['ignore_mfa' => true])->allowed)) {
            BillingRules::fail('invoice', 'approver_view');
        }
    }

    private function subject(ApprovalRequest $approval): ?Invoice
    {
        return $approval->subject_type === Invoice::class ? Invoice::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
