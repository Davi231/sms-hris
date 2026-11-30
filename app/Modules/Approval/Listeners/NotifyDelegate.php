<?php

namespace App\Modules\Approval\Listeners;

use App\Modules\Approval\Events\ApprovalDelegationGranted;
use App\Modules\Notification\Notifier;

class NotifyDelegate
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(ApprovalDelegationGranted $event): void
    {
        $d = $event->delegation;

        $this->notifier->notify('approval.delegation.granted', [$d->delegate_id], ['delegator' => $d->delegator?->name ?? ''], ['route' => 'approvals.index'], "delegation:{$d->id}");
    }
}
