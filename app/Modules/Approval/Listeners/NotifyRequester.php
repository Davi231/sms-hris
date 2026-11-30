<?php

namespace App\Modules\Approval\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Notification\Notifier;

/** Pemohon diberi tahu keputusan final. Alasan TIDAK ikut dikirim (dibuka di detail setelah pemeriksaan izin). */
class NotifyRequester
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(ApprovalFinalized $event): void
    {
        $request = $event->request;

        if ($request->finalized_by === $request->requester_id) {
            return; // pemohon sendiri yang membatalkan
        }

        $this->notifier->notify("approval.request.{$event->outcome}", [$request->requester_id], ['type' => $request->transaction_type, 'request' => $request->public_id],
            ['route' => 'approvals.show', 'params' => [$request->public_id]], "final:{$request->public_id}");
    }
}
