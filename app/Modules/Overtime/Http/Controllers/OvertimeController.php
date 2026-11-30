<?php

namespace App\Modules\Overtime\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Employee\Models\Employee;
use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\RealizeOvertime;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Overtime\OvertimeCalculator;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/** UI-OVT-01 Management: permintaan, rincian, realisasi atas nama, verifikasi, dan pembatalan. Dibatasi scope; perubahan lewat Action. */
class OvertimeController extends Controller
{
    use RespondsWithFeedback;

    private const LINK_MINUTES = 5;

    public function index(Request $request, EmployeeRecordScope $scope)
    {
        $status = in_array($request->query('status'), OvertimeRequest::STATUSES, true) ? $request->query('status') : '';
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        [$from, $to] = [$this->date($request, 'from'), $this->date($request, 'to')];

        $rows = $scope->requests(OvertimeRequest::query(), $request->user(), ['OVT.view'])->with(['employee', 'site'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($from !== null, fn ($q) => $q->whereDate('work_date', '>=', $from))->when($to !== null, fn ($q) => $q->whereDate('work_date', '<=', $to))
            ->when($search !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')))
            ->orderByDesc('work_date')->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('ovt::index', ['rows' => $rows, 'status' => $status, 'search' => $search, 'from' => $from, 'to' => $to]);
    }

    /** Filter tanggal opsional; isian yang tidak sah diabaikan. */
    private function date(Request $request, string $key): ?string
    {
        try {
            return $request->query($key) ? ShiftRules::date($request->query($key), $key) : null;
        } catch (ValidationException) {
            return null;
        }
    }

    public function show(Request $request, OvertimeRequest $overtime, OvertimeCalculator $calculator)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OVT.view', $overtime);
        $overtime->load(['employee', 'site']);
        $status = $overtime->getAttribute('status');
        $reviews = Gate::forUser($user)->allows('OVT.review', $overtime);
        $own = $overtime->employee->user_id === $user->id;
        $canRealize = $reviews && in_array($status, ['approved', 'realized'], true);

        return view('ovt::show', [
            'overtime' => $overtime,
            'approval' => ApprovalRequest::query()->where('subject_type', OvertimeRequest::class)->where('subject_id', $overtime->id)->latest('id')->first(),
            'evidence' => $overtime->evidence_path ? URL::temporarySignedRoute('ovt.evidence', now()->addMinutes(self::LINK_MINUTES), ['overtime' => $overtime->id]) : null,
            'canRealize' => $canRealize, 'measured' => $canRealize ? $calculator->fromAttendance($overtime) : null,
            'canVerify' => $reviews && ! $own && $status === 'realized', 'typedByMe' => $overtime->typedManuallyBy($user->id),
            'canReverse' => $reviews && ! $own && in_array($status, ['approved', 'realized', 'verified'], true),
        ]);
    }

    public function realize(Request $request, OvertimeRequest $overtime, RealizeOvertime $realize): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OVT.review', $overtime);
        $data = $request->validate(['start_time' => ['nullable', 'string', 'max:5'], 'end_time' => ['nullable', 'string', 'max:5'], 'evidence' => ['nullable', 'file', 'max:5120'],
            'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $realize->handle($request->user(), $overtime, $data, $data['key']), 'ovt::ovt.ui.realized_ok', route('ovt.show', $overtime));
    }

    public function verify(Request $request, OvertimeRequest $overtime, VerifyOvertime $verify): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OVT.review', $overtime);
        // Dialog tolak mengirim alasannya sebagai `reason`.
        $data = $request->validate(['decision' => ['required', 'in:verify,decline'], 'extra_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'], 'note' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $verify->handle($request->user(), $overtime, $data['decision'], (int) ($data['extra_minutes'] ?? 0), $data['note'] ?? $data['reason'] ?? null, $data['key'], $version),
            $data['decision'] === 'verify' ? 'ovt::ovt.ui.verified_ok' : 'ovt::ovt.ui.declined_ok', route('ovt.show', $overtime));
    }

    public function cancel(Request $request, OvertimeRequest $overtime, CancelOvertime $cancel): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OVT.review', $overtime);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $cancel->handle($request->user(), $overtime, $data['reason'], $data['key']), 'ovt::ovt.ui.cancelled_ok', route('ovt.show', $overtime));
    }

    public function evidence(Request $request, OvertimeRequest $overtime, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('OVT.view', $overtime);
        abort_if($overtime->evidence_path === null || ! Storage::disk('overtime')->exists($overtime->evidence_path), 404);
        $audit->record('overtime.evidence.viewed', actor: $request->user(), object: $overtime, critical: true);

        return Storage::disk('overtime')->response($overtime->evidence_path, $overtime->number().'.'.pathinfo($overtime->evidence_path, PATHINFO_EXTENSION),
            ['Content-Type' => $overtime->evidence_mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], $overtime->evidence_mime === 'application/pdf' ? 'attachment' : 'inline');
    }
}
