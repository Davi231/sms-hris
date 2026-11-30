<?php

namespace App\Modules\Payroll\Listeners;

use App\Models\User;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\PayRules;
use App\Support\Audit\AuditLogger;

/** PAY-005: disetujui orang selain penghitung dan pengaju; hasil menjadi beku. */
class ApplyPayrollOutcome
{
    public function __construct(private readonly AuditLogger $audit, private readonly PayRules $rules) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->period($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $period = $this->period($event->request);

        if ($period === null) {
            return;
        }

        $decider = (int) $event->request->finalized_by;

        if ($event->outcome === 'approved') {
            // Semua penyetuju (juga tahap sebelumnya): bukan pembentuk angka, dan boleh melihat nominalnya.
            $approvers = ApprovalDecision::query()->where('request_id', $event->request->id)->where('decision', 'approve')->pluck('actor_id')->push($decider)->map(fn ($id) => (int) $id)->unique();

            if ($approvers->intersect($this->rules->makers($period))->isNotEmpty()) {
                PayRules::fail('period', 'own');
            }

            if (User::query()->whereIn('id', $approvers)->get()->contains(fn (User $user) => ! $this->rules->maySeeAmounts($user, $period))) {
                PayRules::fail('period', 'approver_field');
            }

            $period->update(['status' => 'approved', 'approved_by' => $decider, 'approved_at' => now()]);
        } else {
            $period->update(['status' => 'calculated', 'reviewed_by' => null]);
        }

        $this->audit->record('payroll.period.'.($event->outcome === 'approved' ? 'approved' : 'returned'), actor: $decider, object: $period, critical: true, version: $period->revision);
    }

    private function period(ApprovalRequest $approval): ?PayrollPeriod
    {
        return $approval->subject_type === PayrollPeriod::class ? PayrollPeriod::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
