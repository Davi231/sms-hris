<?php

namespace App\Modules\Helpdesk\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Helpdesk\ServiceCalendar;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Helpdesk\TicketAttachments;
use App\Modules\Helpdesk\TicketNotices;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/** HLP-001/002: tiket baru milik sendiri, nomor unik, antrean menurut kategori; tanpa petugas masuk antrean umum (kecuali rahasia). */
class CreateTicket
{
    use Idempotent;

    public function __construct(private readonly TicketAccess $access, private readonly TicketAttachments $attachments, private readonly ServiceCalendar $calendar,
        private readonly EmployeeEmploymentReader $employments, private readonly TicketNotices $notices, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  category_id, subject, message, attachment */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Ticket
    {
        Gate::forUser($actor)->authorize('HLP.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
        $employee = Employee::query()->where('user_id', $actor->getKey())->first() ?? TicketAccess::fail('category_id', 'unlinked');
        $subject = trim((string) ($data['subject'] ?? ''));
        $body = trim((string) ($data['message'] ?? ''));

        if ($subject === '' || mb_strlen($subject) > 150) {
            TicketAccess::fail('subject', 'subject');
        }

        if ($body === '' || mb_strlen($body) > 5000) {
            TicketAccess::fail('message', 'message');
        }

        $result = null;
        $stored = [];

        try {
            $this->once('hlp.create.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $employee, $data, $subject, $body, &$result, &$stored) {
                $category = TicketCategory::query()->where('status', 'active')->find((int) ($data['category_id'] ?? 0)) ?? TicketAccess::fail('category_id', 'category');
                $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering(BusinessDate::today())->orderBy('id')->first();
                $unit = $this->employments->on($employee, BusinessDate::now())?->unit_id;
                $attributes = Ticket::attributesFor($unit, $placement?->project_id, $placement?->site_id, $category->id, $actor->getKey());

                // EX-HLP: antrean tanpa petugas jatuh ke antrean umum; tiket rahasia tetap rahasia dan hanya ditandai. TODO-DEC-07
                $queue = $category->queue;
                $fallback = $this->access->holders($queue, $attributes)->isEmpty();

                if ($fallback && $queue !== 'confidential') {
                    $queue = 'general';
                }

                $stored = $this->attachments->store($data['attachment'] ?? null);

                do {
                    $number = 'HLP-'.now()->format('ym').'-'.Str::upper(Str::random(6));
                } while (Ticket::query()->where('number', $number)->exists());

                $ticket = Ticket::create([
                    'number' => $number, 'employee_id' => $employee->id, 'category_id' => $category->id, 'queue' => $queue, 'fallback' => $fallback,
                    'unit_id' => $unit, 'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id, 'subject' => $subject,
                    'priority' => $category->default_priority, 'status' => 'open',
                    'first_response_due_at' => $this->calendar->due(now(), $category->first_response_hours),
                    'resolve_due_at' => $this->calendar->due(now(), $category->resolve_hours),
                ]);
                $ticket->messages()->create($stored + ['user_id' => $actor->getKey(), 'from_agent' => false, 'body' => $body]);
                $ticket->events()->create(['user_id' => $actor->getKey(), 'action' => 'created', 'to_status' => 'open']);
                $this->audit->record('hlp.ticket.created', actor: $actor, object: $ticket, metadata: ['number' => $number, 'queue' => $queue, 'fallback' => $fallback]);
                $this->notices->agents('hlp.ticket.new', $ticket, 'hlp.new.'.$ticket->id);
                $result = $ticket;
            });
        } catch (Throwable $e) {
            $this->attachments->forget($stored); // berkas tidak tersisa bila transaksi batal

            throw $e;
        }

        return $result;
    }
}
