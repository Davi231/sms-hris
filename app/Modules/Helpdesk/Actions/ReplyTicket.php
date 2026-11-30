<?php

namespace App\Modules\Helpdesk\Actions;

use App\Models\User;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketMessage;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Helpdesk\TicketAttachments;
use App\Modules\Helpdesk\TicketNotices;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** HLP-003: balasan hanya oleh pemilik tiket atau petugas antreannya. Resolve tidak mengubah data payroll atau kontrak. */
class ReplyTicket
{
    use Idempotent;

    public function __construct(private readonly TicketAccess $access, private readonly TicketAttachments $attachments, private readonly TicketNotices $notices, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  message, attachment, need_info (petugas) */
    public function handle(User $actor, Ticket $ticket, array $data, string $idempotencyKey): ?TicketMessage
    {
        $owner = $this->access->isOwner($actor, $ticket);

        if ($owner) {
            Gate::forUser($actor)->authorize('HLP.submit', $ticket);
        } else {
            $this->access->authorizeAgent($actor, $ticket, 'reply');
        }

        $body = trim((string) ($data['message'] ?? ''));

        if ($body === '' || mb_strlen($body) > 5000) {
            TicketAccess::fail('message', 'message');
        }

        $result = null;
        $stored = [];

        try {
            $this->once('hlp.reply.'.$ticket->id.'.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $ticket, $data, $body, $owner, &$result, &$stored) {
                $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);

                if (! $locked->isActive()) {
                    TicketAccess::fail('message', 'not_active');
                }

                $stored = $this->attachments->store($data['attachment'] ?? null);
                $result = $locked->messages()->create($stored + ['user_id' => $actor->getKey(), 'from_agent' => ! $owner, 'body' => $body]);
                $from = $locked->status;

                if ($owner) {
                    $locked->status = $from === 'waiting_employee' ? 'in_progress' : $from;
                } else {
                    $locked->first_responded_at ??= now();
                    $locked->assigned_to ??= $actor->getKey();
                    $locked->status = ($data['need_info'] ?? false) ? 'waiting_employee' : 'in_progress';
                }

                $locked->save();

                if ($locked->status !== $from) {
                    $locked->events()->create(['user_id' => $actor->getKey(), 'action' => 'replied', 'from_status' => $from, 'to_status' => $locked->status]);
                }

                $this->audit->record('hlp.ticket.replied', actor: $actor, object: $locked, metadata: ['number' => $locked->number, 'by' => $owner ? 'owner' : 'agent']);
                $owner ? $this->notices->agents('hlp.ticket.reply', $locked, 'hlp.reply.'.$result->id) : $this->notices->owner('hlp.ticket.reply', $locked, 'hlp.reply.'.$result->id);
            });
        } catch (Throwable $e) {
            $this->attachments->forget($stored);

            throw $e;
        }

        return $result;
    }
}
