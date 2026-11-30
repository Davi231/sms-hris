<?php

namespace App\Modules\Helpdesk\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\ServiceCalendar;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Helpdesk\TicketNotices;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** HLP-005: selesaikan, tutup, buka kembali, dan eskalasi manual, dengan alasan dan histori yang terlihat pemilik tiket. */
class ProgressTicket
{
    use Idempotent;

    public function __construct(private readonly TicketAccess $access, private readonly ServiceCalendar $calendar, private readonly Parameters $parameters, private readonly TicketNotices $notices,
        private readonly AuditLogger $audit) {}

    /** langkah => [status asal, boleh pemilik, aksi petugas, alasan wajib] */
    public const STEPS = [
        'resolve' => [Ticket::ACTIVE, false, 'resolve', true],
        'close' => [['resolved'], true, 'resolve', false],
        'reopen' => [['resolved', 'closed'], true, 'resolve', true],
        'escalate' => [Ticket::ACTIVE, false, 'assign', true],
    ];

    public function handle(User $actor, Ticket $ticket, string $step, ?string $reason, string $idempotencyKey): ?Ticket
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        [$from, $ownerAllowed, $agentAction, $reasonRequired] = self::STEPS[$step];
        $owner = $this->access->isOwner($actor, $ticket);

        if ($owner) {
            abort_unless($ownerAllowed, 403);
            Gate::forUser($actor)->authorize('HLP.submit', $ticket);
        } else {
            $this->access->authorizeAgent($actor, $ticket, $agentAction);
        }

        $reason = trim((string) $reason);

        if (($reasonRequired && $reason === '') || mb_strlen($reason) > 2000) {
            TicketAccess::fail('reason', 'reason');
        }

        $result = null;

        $this->once('hlp.'.$step.'.'.$ticket->id.'.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $ticket, $step, $from, $reason, $owner, &$result) {
            $locked = Ticket::query()->with('category')->lockForUpdate()->findOrFail($ticket->id);
            $previous = $locked->status;

            if (! in_array($previous, $from, true)) {
                TicketAccess::fail('reason', 'step');
            }

            if ($step === 'resolve') {
                $locked->first_responded_at ??= now();
                $locked->fill(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => $reason, 'assigned_to' => $locked->assigned_to ?? $actor->getKey()]);
            } elseif ($step === 'close') {
                $locked->fill(['status' => 'closed', 'closed_at' => now()]);
            } elseif ($step === 'reopen') {
                $days = $this->parameters->get('hlp.reopen_days'); // TODO-DEC-07: null = tanpa batas waktu

                if ($days !== null && $locked->resolved_at !== null && $locked->resolved_at->addDays((int) $days)->isPast()) {
                    TicketAccess::fail('reason', 'reopen_window', ['days' => $days]);
                }

                // Siklus SLA baru dihitung dari saat dibuka kembali. TODO-DEC-07
                $locked->fill(['status' => 'reopened', 'resolved_at' => null, 'closed_at' => null, 'escalated_at' => null, 'resolution' => null,
                    'resolve_due_at' => $this->calendar->due(now(), $locked->category->resolve_hours)]);
            } else {
                if ($locked->escalated_at !== null) {
                    TicketAccess::fail('reason', 'already_escalated');
                }

                $locked->fill(['escalated_at' => now()]);
            }

            $locked->save();
            $locked->events()->create(['user_id' => $actor->getKey(), 'action' => $step, 'from_status' => $previous, 'to_status' => $locked->status, 'reason' => $reason === '' ? null : $reason]);
            $this->audit->record('hlp.ticket.'.['resolve' => 'resolved', 'close' => 'closed', 'reopen' => 'reopened', 'escalate' => 'escalated'][$step], actor: $actor, object: $locked,
                metadata: ['number' => $locked->number, 'by' => $owner ? 'owner' : 'agent']);
            $dedup = 'hlp.'.$step.'.'.$locked->id.'.'.$locked->events()->count();

            if ($step === 'escalate') {
                $this->notices->agents('hlp.ticket.escalated', $locked, $dedup);
            } else {
                $owner ? $this->notices->agents('hlp.ticket.status', $locked, $dedup) : $this->notices->owner('hlp.ticket.status', $locked, $dedup);
            }

            $result = $locked;
        });

        return $result;
    }
}
