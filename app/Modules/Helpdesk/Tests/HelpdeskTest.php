<?php

use App\Modules\Config\Parameters;
use App\Modules\Helpdesk\Actions\AssignTicket;
use App\Modules\Helpdesk\Actions\ProgressTicket;
use App\Modules\Helpdesk\Actions\ReplyTicket;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\ServiceCalendar;
use App\Modules\Helpdesk\TicketEscalation;
use App\Modules\Notification\Models\InboxMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\HelpdeskFixtures as H;

beforeEach(function () {
    H::boot();
    $this->worker = H::employee();
});

it('creates a numbered ticket and routes it to the category queue without leaking content into notifications', function () {
    $payroll = H::payroll();
    $ticket = H::ticket($this->worker['user'], 'PAYROLL', 'Gaji kurang');

    expect($ticket->number)->toStartWith('HLP-')->and($ticket->queue)->toBe('payroll')->and($ticket->fallback)->toBeFalse()
        ->and($ticket->resolve_due_at)->toBeNull()
        ->and(DB::table('hlp_messages')->value('body'))->not->toContain('Isi tiket');

    $notice = InboxMessage::query()->where('recipient_id', $payroll->id)->sole();
    expect(json_encode($notice->params))->toContain($ticket->number)->not->toContain('Gaji kurang');
});

it('falls back to the general queue when nobody serves the queue, but never for confidential tickets', function () {
    $salary = H::ticket($this->worker['user'], 'PAYROLL');
    $secret = H::ticket($this->worker['user'], 'CONFIDENTIAL');

    expect([$salary->queue, $salary->fallback])->toBe(['general', true])
        ->and([$secret->queue, $secret->fallback])->toBe(['confidential', true]);
});

it('runs reply, assign, resolve, reopen and close with reasons and keeps the history', function () {
    $agent = H::agent();
    $owner = $this->worker['user'];
    $ticket = H::ticket($owner, 'OTHER', 'Seragam', ['attachment' => UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n%%EOF")]);
    expect($ticket->messages()->sole()->attachment_name)->toBe('bukti.pdf');
    $progress = app(ProgressTicket::class);
    $key = fn () => (string) Str::uuid();

    app(AssignTicket::class)->handle($agent, $ticket, ['assignee_id' => $agent->id, 'priority' => 'high'], $key());
    app(ReplyTicket::class)->handle($agent, $ticket->fresh(), ['message' => 'Ukuran?', 'need_info' => true], $key());
    expect($ticket->fresh()->status)->toBe('waiting_employee')->and($ticket->fresh()->first_responded_at)->not->toBeNull();
    app(ReplyTicket::class)->handle($owner, $ticket->fresh(), ['message' => 'L'], $key());
    expect($ticket->fresh()->status)->toBe('in_progress');

    expect(fn () => $progress->handle($agent, $ticket->fresh(), 'resolve', ' ', $key()))->toThrow(ValidationException::class);
    $progress->handle($agent, $ticket->fresh(), 'resolve', 'Sudah dikirim', $key());
    expect(fn () => app(ReplyTicket::class)->handle($owner, $ticket->fresh(), ['message' => 'x'], $key()))->toThrow(ValidationException::class);
    $progress->handle($owner, $ticket->fresh(), 'reopen', 'Belum sampai', $key());
    $progress->handle($agent, $ticket->fresh(), 'resolve', 'Sudah diterima', $key());
    $progress->handle($owner, $ticket->fresh(), 'close', null, $key());

    expect($ticket->fresh()->status)->toBe('closed')
        ->and($ticket->events()->pluck('action')->all())->toBe(['created', 'assigned', 'replied', 'replied', 'resolve', 'reopen', 'resolve', 'close']);
});

it('does not let the owner resolve and does not let a general viewer act without the action permission', function () {
    $ticket = H::ticket($this->worker['user']);
    $viewer = H::agent(['HLP.view']);

    expect(fn () => app(ProgressTicket::class)->handle($this->worker['user'], $ticket, 'resolve', 'x', 'k1'))->toThrow(HttpException::class)
        ->and(fn () => app(ProgressTicket::class)->handle($viewer, $ticket, 'resolve', 'x', 'k2'))->toThrow(HttpException::class)
        ->and($ticket->fresh()->status)->toBe('open');
});

it('computes SLA on the service calendar and escalates an overdue ticket once without closing it', function () {
    config(['hris.business_timezone' => 'Asia/Jakarta']);
    $agent = H::agent();
    H::category('OTHER')->update(['first_response_hours' => 1, 'resolve_hours' => 4]);
    $ticket = H::ticket($this->worker['user']);
    expect($ticket->resolve_due_at->diffInHours($ticket->created_at, true))->toEqualWithDelta(4, 0.1);

    expect(app(TicketEscalation::class)->run())->toBe(0);
    Carbon::setTestNow(now()->addHours(5));

    expect(app(TicketEscalation::class)->run())->toBe(1)->and(app(TicketEscalation::class)->run())->toBe(0)
        ->and($ticket->fresh()->status)->toBe('open')->and($ticket->fresh()->escalated_at)->not->toBeNull()
        ->and(InboxMessage::query()->where('recipient_id', $agent->id)->where('event_key', 'hlp.ticket.escalated')->count())->toBe(1);
});

it('skips closed days and hours when computing a due date', function () {
    // Senin-Jumat 08-17 WIB (contoh uji). Jumat 16.00 WIB + 2 jam = Senin 09.00 WIB.
    $parameters = Mockery::mock(Parameters::class);
    $parameters->shouldReceive('get')->andReturnUsing(fn (string $key) => ['hlp.sla_work_days' => [1, 2, 3, 4, 5], 'hlp.sla_day_start' => 8, 'hlp.sla_day_end' => 17][$key]);
    $due = (new ServiceCalendar($parameters))->due(Carbon::parse('2026-12-04 16:00', 'Asia/Jakarta'), 2);

    expect($due->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'))->toBe('2026-12-07 09:00');
});

it('shows the portal pages to the owner and the queue to the agent', function () {
    $agent = H::agent();
    $ticket = H::ticket($this->worker['user'], 'OTHER', 'Jadwal tidak muncul');

    $this->actingAs($this->worker['user'])->get('/employee/helpdesk')->assertOk()->assertSee($ticket->number);
    $this->get('/employee/helpdesk/create')->assertOk();
    $this->get('/employee/helpdesk/'.$ticket->id)->assertOk()->assertSee('Jadwal tidak muncul');
    $this->actingAs($agent)->get('/helpdesk')->assertOk()->assertSee('Jadwal tidak muncul');
    $this->get('/helpdesk/'.$ticket->id)->assertOk();
    $this->post('/helpdesk/'.$ticket->id.'/resolve', ['reason' => 'Sudah diperbaiki', 'key' => 'http-1'])->assertRedirect();
    expect(Ticket::query()->find($ticket->id)->status)->toBe('resolved');
});
