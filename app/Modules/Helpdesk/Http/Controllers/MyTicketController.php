<?php

namespace App\Modules\Helpdesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Helpdesk\Actions\CreateTicket;
use App\Modules\Helpdesk\Actions\ProgressTicket;
use App\Modules\Helpdesk\Actions\ReplyTicket;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Helpdesk\Models\TicketMessage;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Helpdesk\TicketAttachments;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: buat dan pantau tiket milik sendiri (ESS-005). Tiket orang lain: 404. */
class MyTicketController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly TicketAccess $access) {}

    public function index(Request $request)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('HLP.view', new SimulatedResource(['owner_user_id' => $user->getKey()]));
        $employee = Employee::query()->where('user_id', $user->getKey())->first();

        return view('hlp::mine', ['employee' => $employee, 'rows' => $employee ? Ticket::query()->where('employee_id', $employee->id)->with('category')->orderByDesc('id')->paginate(15) : null,
            'canCreate' => $employee !== null && Gate::forUser($user)->allows('HLP.submit', new SimulatedResource(['owner_user_id' => $user->getKey()]))]);
    }

    public function create()
    {
        return view('hlp::create', ['categories' => TicketCategory::query()->where('status', 'active')->orderBy('name')->get()]);
    }

    public function store(Request $request, CreateTicket $create): RedirectResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer'], 'subject' => ['required', 'string', 'max:150'], 'message' => ['required', 'string', 'max:5000'], 'attachment' => ['nullable', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $create->handle($request->user(), $data, $data['key']), 'hlp::hlp.ui.created_ok', route('hlp.mine'));
    }

    public function show(Request $request, Ticket $ticket)
    {
        $this->own($request, $ticket);

        return view('hlp::mine_show', ['ticket' => $ticket->load(['category', 'messages.author', 'events']), 'canReply' => $ticket->isActive() && Gate::allows('HLP.submit', $ticket),
            'steps' => collect(ProgressTicket::STEPS)->filter(fn (array $s) => $s[1] && in_array($ticket->status, $s[0], true))->keys()]);
    }

    public function reply(Request $request, Ticket $ticket, ReplyTicket $reply): RedirectResponse
    {
        $this->own($request, $ticket);
        $data = $request->validate(['message' => ['required', 'string', 'max:5000'], 'attachment' => ['nullable', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $reply->handle($request->user(), $ticket, $data, $data['key']), 'hlp::hlp.ui.done_ok');
    }

    public function step(Request $request, Ticket $ticket, string $step, ProgressTicket $progress): RedirectResponse
    {
        $this->own($request, $ticket);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $ticket, $step, $data['reason'] ?? null, $data['key']), 'hlp::hlp.ui.done_ok');
    }

    public function attachment(Request $request, Ticket $ticket, TicketMessage $message, TicketAttachments $attachments, AuditLogger $audit)
    {
        $this->own($request, $ticket);
        abort_unless((int) $message->ticket_id === (int) $ticket->id, 404);
        $audit->record('hlp.attachment.downloaded', actor: $request->user(), object: $ticket, critical: true, metadata: ['number' => $ticket->number, 'message' => $message->id]);

        return $attachments->download($message);
    }

    private function own(Request $request, Ticket $ticket): void
    {
        abort_unless($this->access->isOwner($request->user(), $ticket), 404);
        Gate::forUser($request->user())->authorize('HLP.view', $ticket);
    }
}
