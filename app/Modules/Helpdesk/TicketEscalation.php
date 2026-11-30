<?php

namespace App\Modules\Helpdesk;

use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Notification\Notifier;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** EX-HLP: SLA terlewat menandai dan memberi tahu petugas. Tiket tidak pernah ditutup otomatis. */
class TicketEscalation
{
    public function __construct(private readonly TicketAccess $access, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public function run(): int
    {
        $due = Ticket::query()->whereIn('status', Ticket::ACTIVE)->whereNull('escalated_at')
            ->where(fn ($q) => $q->where('resolve_due_at', '<', now())->orWhere(fn ($w) => $w->whereNull('first_responded_at')->where('first_response_due_at', '<', now())))
            ->pluck('id');
        $count = 0;

        foreach ($due as $id) {
            $count += DB::transaction(function () use ($id) {
                $ticket = Ticket::query()->lockForUpdate()->find($id);

                if ($ticket === null || $ticket->escalated_at !== null || ! $ticket->isOverdue()) {
                    return 0;
                }

                $ticket->update(['escalated_at' => now()]);
                $ticket->events()->create(['action' => 'escalated', 'from_status' => $ticket->status, 'to_status' => $ticket->status, 'reason' => 'SLA']);
                $this->audit->record('hlp.ticket.escalated', object: $ticket, metadata: ['number' => $ticket->number, 'automatic' => true]);
                // Eskalasi dikirim ke seluruh pemegang antrean, bukan hanya petugas yang memegang.
                $ids = $this->holdersAndAssignee($ticket);
                $this->notifier->notify('hlp.ticket.escalated', $ids, ['request' => $ticket->number],
                    ['route' => 'hlp.show', 'params' => ['ticket' => $ticket->id]], 'hlp.escalated.'.$ticket->id.'.'.$ticket->escalated_at->timestamp);

                return 1;
            });
        }

        return $count;
    }

    /** @return list<int> */
    private function holdersAndAssignee(Ticket $ticket): array
    {
        $ids = $this->access->holders($ticket->queue, $ticket->scopeAttributes())->pluck('id');

        return $ids->push($ticket->assigned_to)->filter()->unique()->values()->all();
    }
}
