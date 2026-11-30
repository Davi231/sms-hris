<?php

namespace App\Modules\Recruitment\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Notification\Notifier;
use App\Modules\Recruitment\Models\Offer;
use App\Support\Audit\AuditLogger;

/** Persetujuan penawaran: disetujui berarti disampaikan ke pelamar (notifikasi tanpa rincian). */
class ApplyOfferOutcome
{
    public function __construct(private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->offer($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $offer = $this->offer($event->request);

        if ($offer === null) {
            return;
        }

        $status = ['approved' => 'offered', 'rejected' => 'rejected'][$event->outcome] ?? 'returned';
        $offer->update(['status' => $status]);
        $this->audit->record('recruitment.offer.'.$status, actor: $event->request->finalized_by, object: $offer, critical: true);

        if ($status === 'offered') {
            $application = $offer->candidacy->application;
            $this->notifier->notify('car.offer.available', [$application->user_id], [], ['route' => 'car.applications'], 'car.offer.'.$offer->id);
        }
    }

    private function offer(ApprovalRequest $approval): ?Offer
    {
        return $approval->subject_type === Offer::class ? Offer::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
