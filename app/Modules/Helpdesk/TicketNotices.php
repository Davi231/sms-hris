<?php

namespace App\Modules\Helpdesk;

use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Notification\Notifier;

/** Notifikasi tiket: hanya nomor tiket, tanpa subjek atau isi. */
class TicketNotices
{
    public function __construct(private readonly Notifier $notifier, private readonly TicketAccess $access) {}

    /** Ke petugas yang memegang tiket; bila belum ada, ke seluruh pemegang antrean. */
    public function agents(string $event, Ticket $ticket, ?string $dedup = null): void
    {
        $ids = $ticket->assigned_to ? [$ticket->assigned_to] : $this->access->holders($ticket->queue, $ticket->scopeAttributes())->pluck('id')->all();
        $this->notifier->notify($event, $ids, ['request' => $ticket->number], ['route' => 'hlp.show', 'params' => ['ticket' => $ticket->id]], $dedup);
    }

    public function owner(string $event, Ticket $ticket, ?string $dedup = null): void
    {
        if ($ticket->employee->user_id) {
            $this->notifier->notify($event, [$ticket->employee->user_id], ['request' => $ticket->number], ['route' => 'hlp.mine.show', 'params' => ['ticket' => $ticket->id]], $dedup);
        }
    }
}
