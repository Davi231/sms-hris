<?php

namespace App\Modules\Reimbursement\Listeners;

use App\Modules\Notification\Notifier;
use App\Modules\Payroll\Events\PaymentsRecorded;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Audit\AuditLogger;

/** Klaim yang dibayar lewat payroll ditandai dibayar saat pembayaran gaji karyawan itu dicatat, selama komponennya masih berlaku. */
class MarkClaimsPaid
{
    public function __construct(private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public function handle(PaymentsRecorded $event): void
    {
        $claims = ReimbursementClaim::query()->where('pay_period_id', $event->periodId)->where('channel', 'payroll')->where('status', 'payment_pending')
            ->whereIn('employee_id', $event->employeeIds)->whereIn('pay_adjustment_id', PayAdjustment::query()->whereNull('removed_at')->select('id'))->lockForUpdate()->get();

        foreach ($claims as $claim) {
            $claim->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $event->actorId, 'payment_reference' => $event->reference]);
            $this->audit->record('reimbursement.claim.paid', actor: $event->actorId, object: $claim, critical: true, metadata: ['channel' => 'payroll']);

            if ($claim->employee->user_id) {
                $this->notifier->notify('rei.claim.paid', [$claim->employee->user_id], ['request' => $claim->number()], ['route' => 'rei.mine.show', 'params' => ['claim' => $claim->id]], 'rei.paid.'.$claim->id);
            }
        }
    }
}
