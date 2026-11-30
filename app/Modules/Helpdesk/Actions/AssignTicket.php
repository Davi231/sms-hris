<?php

namespace App\Modules\Helpdesk\Actions;

use App\Models\User;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Notification\Notifier;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;

/** Tugaskan tiket ke petugas antreannya dan atur prioritas. */
class AssignTicket
{
    use Idempotent;

    public function __construct(private readonly TicketAccess $access, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  assignee_id, priority */
    public function handle(User $actor, Ticket $ticket, array $data, string $idempotencyKey): ?Ticket
    {
        $this->access->authorizeAgent($actor, $ticket, 'assign');
        $assignee = (int) ($data['assignee_id'] ?? 0);
        $priority = (string) ($data['priority'] ?? $ticket->priority);

        if (! in_array($priority, TicketCategory::PRIORITIES, true)) {
            TicketAccess::fail('priority', 'priority');
        }

        $result = null;

        $this->once('hlp.assign.'.$ticket->id.'.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $ticket, $assignee, $priority, &$result) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

            if (! $locked->isActive()) {
                TicketAccess::fail('assignee_id', 'not_active');
            }

            if (! $this->access->holders($locked->queue, $locked->scopeAttributes())->contains(fn (User $u) => (int) $u->getKey() === $assignee)) {
                TicketAccess::fail('assignee_id', 'assignee');
            }

            $from = $locked->status;
            $locked->update(['assigned_to' => $assignee, 'priority' => $priority, 'status' => in_array($from, ['open', 'reopened'], true) ? 'assigned' : $from]);
            $locked->events()->create(['user_id' => $actor->getKey(), 'action' => 'assigned', 'from_status' => $from, 'to_status' => $locked->status]);
            $this->audit->record('hlp.ticket.assigned', actor: $actor, object: $locked, metadata: ['number' => $locked->number, 'assignee' => $assignee, 'priority' => $priority]);

            if ($assignee !== (int) $actor->getKey()) {
                $this->notifier->notify('hlp.ticket.assigned', [$assignee], ['request' => $locked->number], ['route' => 'hlp.show', 'params' => ['ticket' => $locked->id]]);
            }

            $result = $locked;
        });

        return $result;
    }
}
