<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\Actions\CancelLeaveRequest;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveRequestDay;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/** UI-LEV-01 Management: permintaan, rincian, atas nama, kalender, dan rekap. Dibatasi scope (EmployeeRecordScope); perubahan lewat Action. */
class LeaveController extends Controller
{
    use RespondsWithFeedback;

    private const LINK_MINUTES = 5;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly LeaveAccess $access) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), LeaveRequest::STATUSES, true) ? $request->query('status') : '';
        $type = (int) $request->query('type', 0);
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = $this->scope->requests(LeaveRequest::query(), $request->user(), ['LEV.view'])->with(['employee', 'type', 'site'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))->when($type > 0, fn ($q) => $q->where('leave_type_id', $type))
            ->when($search !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')))
            ->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('lev::index', ['rows' => $rows, 'status' => $status, 'type' => $type, 'search' => $search, 'types' => LeaveType::query()->orderBy('name')->pluck('name', 'id'), 'canCreate' => Access::allows('LEV.create')]);
    }

    public function show(Request $request, LeaveRequest $leave, LeaveLedger $ledger)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('LEV.view', $leave);
        $leave->load(['employee', 'type', 'site', 'balance']);
        $approval = ApprovalRequest::query()->where('subject_type', LeaveRequest::class)->where('subject_id', $leave->id)->latest('id')->first();

        return view('lev::show', [
            'leave' => $leave, 'dates' => $leave->dates()->orderBy('date')->get(), 'summary' => $leave->balance ? $ledger->summary($leave->balance) : null, 'approval' => $approval,
            'attachment' => $leave->attachment_path ? URL::temporarySignedRoute('lev.attachment', now()->addMinutes(self::LINK_MINUTES), ['leave' => $leave->id]) : null,
            'canWithdraw' => $leave->status() === 'in_review' && $approval?->requester_id === $user->id,
            'canReverse' => $leave->status() === 'approved' && $leave->employee->user_id !== $user->id && Gate::forUser($user)->allows('LEV.review', $leave),
        ]);
    }

    public function create(Request $request)
    {
        $number = trim((string) $request->query('number', ''));
        // Di luar akses tidak dibedakan dari nomor yang tidak ada.
        $employee = $number === '' ? null : $this->scope->employees($request->user(), ['LEV.create'])->where('employee_number', $number)->first();

        return view('lev::create', ['number' => $number, 'employee' => $employee, 'unknown' => $number !== '' && $employee === null, 'types' => LeaveType::query()->where('status', 'active')->orderBy('name')->get()]);
    }

    public function store(Request $request, SubmitLeaveRequest $submit): RedirectResponse
    {
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'leave_type_id' => ['required', 'integer'], 'start_date' => ['required', 'string', 'max:10'], 'end_date' => ['required', 'string', 'max:10'],
            'reason' => ['required', 'string', 'max:500'], 'attachment' => ['nullable', 'file', 'max:5120'], 'key' => ['required', 'string', 'max:100']]);
        // Di luar scope tetap 404 (bukan pesan penolakan pada halaman).
        Gate::forUser($request->user())->authorize('LEV.create', $this->access->employee(Employee::query()->findOrFail($data['employee_id'])));

        return $this->act(fn () => $submit->handle($request->user(), null, $data, $data['key']), 'lev::lev.ui.submitted_ok', route('lev.index'));
    }

    public function cancel(Request $request, LeaveRequest $leave, CancelLeaveRequest $cancel): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('LEV.view', $leave);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $cancel->handle($request->user(), $leave, $data['reason'], $data['key']), 'lev::lev.ui.cancelled_ok', route('lev.show', $leave));
    }

    public function attachment(Request $request, LeaveRequest $leave, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('LEV.view', $leave);
        abort_if($leave->attachment_path === null || ! Storage::disk('leave')->exists($leave->attachment_path), 404);
        $audit->record('leave.attachment.viewed', actor: $request->user(), object: $leave, critical: true);

        return Storage::disk('leave')->response($leave->attachment_path, $leave->number().'.'.pathinfo($leave->attachment_path, PATHINFO_EXTENSION),
            ['Content-Type' => $leave->attachment_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], $leave->attachment_mime === 'application/pdf' ? 'attachment' : 'inline');
    }

    public function calendar(Request $request)
    {
        $month = (string) $request->query('month', '');
        $first = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? Carbon::parse($month.'-01') : BusinessDate::now()->startOfMonth();
        $visible = $this->scope->requests(LeaveRequest::query(), $request->user(), ['LEV.view'])->whereIn('status', ['approved', 'in_review'])
            ->whereDate('start_date', '<=', $first->copy()->endOfMonth()->toDateString())->whereDate('end_date', '>=', $first->toDateString())->with(['employee', 'type'])->get()->keyBy('id');
        $days = LeaveRequestDay::query()->whereIn('request_id', $visible->keys())->whereNotNull('active_key')->whereDate('date', '>=', $first->toDateString())->whereDate('date', '<=', $first->copy()->endOfMonth()->toDateString())
            ->orderBy('date')->get()->groupBy(fn (LeaveRequestDay $d) => $d->date->toDateString())
            ->map(fn ($rows) => $rows->map(fn (LeaveRequestDay $d) => $visible[$d->request_id])->sortBy(fn (LeaveRequest $r) => $r->employee->full_name)->values());

        return view('lev::calendar', ['month' => $first->format('Y-m'), 'first' => $first, 'days' => $days, 'previous' => $first->copy()->subMonth()->format('Y-m'), 'next' => $first->copy()->addMonth()->format('Y-m')]);
    }

    public function recap(Request $request)
    {
        $date = function (string $key, string $default) use ($request) {
            try {
                return $request->query($key) ? ShiftRules::date($request->query($key), $key) : $default;
            } catch (ValidationException) {
                return $default;
            }
        };
        [$from, $to] = [$date('from', BusinessDate::now()->startOfMonth()->toDateString()), $date('to', BusinessDate::now()->endOfMonth()->toDateString())];
        $visible = $this->scope->requests(LeaveRequest::query(), $request->user(), ['LEV.view'])->where('status', 'approved')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->with(['employee', 'type'])->get()->keyBy('id');
        $counts = LeaveRequestDay::query()->whereIn('request_id', $visible->keys())->whereNotNull('active_key')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->countBy('request_id');
        $rows = $counts->map(fn (int $days, int $id) => ['employee' => $visible[$id]->employee, 'type' => $visible[$id]->type, 'days' => $days])
            ->groupBy(fn (array $r) => $r['employee']->id.':'.$r['type']->id)->map(fn ($group) => ['days' => $group->sum('days')] + $group->first())->sortBy(fn (array $r) => $r['employee']->full_name.$r['type']->code)->values();

        return view('lev::recap', ['rows' => $rows, 'from' => $from, 'to' => $to]);
    }
}
