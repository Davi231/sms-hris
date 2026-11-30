<?php

namespace App\Modules\Helpdesk\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Helpdesk\Actions\AssignTicket;
use App\Modules\Helpdesk\Actions\ProgressTicket;
use App\Modules\Helpdesk\Actions\ReplyTicket;
use App\Modules\Helpdesk\Actions\SaveTicketCategory;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Helpdesk\Models\TicketMessage;
use App\Modules\Helpdesk\TicketAccess;
use App\Modules\Helpdesk\TicketAttachments;
use App\Support\Audit\AuditLogger;
use App\Support\Concurrency\RecordVersion;
use App\Support\Export\Csv;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: antrean tiket menurut izin antrean dan scope, percakapan, penugasan, status, ekspor, dan kategori. */
class HelpdeskController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly TicketAccess $access) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $this->filters($request);
        $rows = $this->query($request, $filters)->with(['category', 'employee', 'assignee'])->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('hlp::index', ['rows' => $rows, 'filters' => $filters, 'canExport' => Gate::forUser($user)->allows('HLP.export'),
            'canConfigure' => Gate::forUser($user)->allows('HLP.configure'),
            'overdue' => $this->overdue($this->access->visible(Ticket::query(), $user))->count()]);
    }

    public function show(Request $request, Ticket $ticket, AuditLogger $audit)
    {
        $user = $request->user();
        $this->access->authorizeAgent($user, $ticket);

        if ($ticket->queue === 'confidential') {
            $audit->record('hlp.ticket.viewed', actor: $user, object: $ticket, critical: true, metadata: ['number' => $ticket->number]);
        }

        return view('hlp::show', ['ticket' => $ticket->load(['category', 'employee', 'assignee', 'messages.author', 'events']),
            'assignees' => $this->access->holders($ticket->queue, $ticket->scopeAttributes()),
            'canReply' => $ticket->isActive() && $this->access->agentCan($user, $ticket, 'reply'),
            'canAssign' => $ticket->isActive() && $this->access->agentCan($user, $ticket, 'assign'),
            'steps' => collect(ProgressTicket::STEPS)->filter(fn (array $s, string $name) => in_array($ticket->status, $s[0], true)
                && $this->access->agentCan($user, $ticket, $s[2]) && ! ($name === 'escalate' && $ticket->escalated_at !== null))->keys()]);
    }

    public function reply(Request $request, Ticket $ticket, ReplyTicket $reply): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:5000'], 'attachment' => ['nullable', 'file'], 'need_info' => ['nullable', 'boolean'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $reply->handle($request->user(), $ticket, $data, $data['key']), 'hlp::hlp.ui.done_ok');
    }

    public function assign(Request $request, Ticket $ticket, AssignTicket $assign): RedirectResponse
    {
        $data = $request->validate(['assignee_id' => ['required', 'integer'], 'priority' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $assign->handle($request->user(), $ticket, $data, $data['key']), 'hlp::hlp.ui.done_ok');
    }

    public function step(Request $request, Ticket $ticket, string $step, ProgressTicket $progress): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $ticket, $step, $data['reason'] ?? null, $data['key']), 'hlp::hlp.ui.done_ok');
    }

    public function attachment(Request $request, Ticket $ticket, TicketMessage $message, TicketAttachments $attachments, AuditLogger $audit)
    {
        $this->access->authorizeAgent($request->user(), $ticket);
        abort_unless((int) $message->ticket_id === (int) $ticket->id, 404);
        $audit->record('hlp.attachment.downloaded', actor: $request->user(), object: $ticket, critical: true, metadata: ['number' => $ticket->number, 'message' => $message->id]);

        return $attachments->download($message);
    }

    /** Ringkasan tanpa subjek dan isi; hanya tiket yang terlihat dan berada dalam jangkauan izin ekspor. */
    public function export(Request $request, AuditLogger $audit)
    {
        $user = $request->user();
        $rows = $this->query($request, $this->filters($request))->with(['category', 'employee'])->orderBy('id')->limit(Csv::MAX_ROWS)->get()
            ->filter(fn (Ticket $t) => Gate::forUser($user)->allows('HLP.export', $t))->values();
        $audit->record('hlp.ticket.exported', actor: $user, critical: true, metadata: ['rows' => $rows->count(), 'filters' => $this->filters($request)]);
        $columns = ['number', 'category', 'queue', 'status', 'priority', 'created_at', 'resolved_at', 'overdue'];

        return response()->streamDownload(function () use ($rows, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns, ',', '"', '');

            foreach ($rows as $t) {
                fputcsv($out, array_map(fn ($v) => Csv::cell($v), [$t->number, $t->category->name, $t->queue, $t->status, $t->priority, $t->created_at->toIso8601String(),
                    $t->resolved_at?->toIso8601String() ?? '', $t->isOverdue() ? '1' : '0']), ',', '"', '');
            }

            fclose($out);
        }, 'tickets.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    public function categories(Request $request)
    {
        Gate::forUser($request->user())->authorize('HLP.configure', new SimulatedResource([]));

        return view('hlp::categories', ['categories' => TicketCategory::query()->orderBy('code')->get()->each(fn ($c) => $c->setAttribute('record_version', RecordVersion::of($c)))]);
    }

    public function storeCategory(Request $request, SaveTicketCategory $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('HLP.configure', new SimulatedResource([]));
        $data = $request->validate(['code' => ['required', 'string', 'max:40'], ...$this->categoryRules()]);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key']), 'hlp::hlp.ui.done_ok', route('hlp.categories'));
    }

    public function updateCategory(Request $request, TicketCategory $category, SaveTicketCategory $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('HLP.configure', new SimulatedResource([]));
        $data = $request->validate($this->categoryRules());
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $data, $data['key'], $category, $version), 'hlp::hlp.ui.done_ok', route('hlp.categories'));
    }

    /** @return array<string, list<string>> */
    private function categoryRules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'queue' => ['required', 'string'], 'default_priority' => ['required', 'string'], 'status' => ['required', 'string'],
            'first_response_hours' => ['nullable', 'string', 'max:6'], 'resolve_hours' => ['nullable', 'string', 'max:6'], 'key' => ['required', 'string', 'max:100']];
    }

    /** @return array{status: string, queue: string, search: string, overdue: bool} */
    private function filters(Request $request): array
    {
        $string = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';

        return ['status' => in_array($string('status'), Ticket::STATUSES, true) ? $string('status') : '', 'queue' => isset(TicketAccess::QUEUES[$string('queue')]) ? $string('queue') : '',
            'search' => mb_substr($string('search'), 0, 100), 'overdue' => $request->boolean('overdue')];
    }

    /** @param array{status: string, queue: string, search: string, overdue: bool} $filters */
    private function query(Request $request, array $filters): Builder
    {
        $like = '%'.addcslashes($filters['search'], '%_\\').'%';

        return $this->access->visible(Ticket::query(), $request->user())
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['queue'] !== '', fn ($q) => $q->where('queue', $filters['queue']))
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like)))
            ->when($filters['overdue'], fn ($q) => $this->overdue($q));
    }

    private function overdue(Builder $query): Builder
    {
        return $query->whereIn('status', Ticket::ACTIVE)->where(fn ($q) => $q->where('resolve_due_at', '<', now())
            ->orWhere(fn ($w) => $w->whereNull('first_responded_at')->where('first_response_due_at', '<', now())));
    }
}
