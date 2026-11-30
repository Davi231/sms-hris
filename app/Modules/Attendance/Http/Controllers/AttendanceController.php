<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Actions\ExportAttendance;
use App\Modules\Attendance\Actions\ReviewAttendance;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\AttendanceStatus;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\RecapReader;
use App\Modules\Project\Models\Project;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftScope;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-ATT-01 Management: daftar per tanggal, rincian, tinjauan, rekap, ekspor. Dibatasi scope; perubahan lewat Action. */
class AttendanceController extends Controller
{
    use RespondsWithFeedback;

    private const PER_PAGE = 25;

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftAccess $access) {}

    public function index(Request $request, RecapReader $recap)
    {
        $user = $request->user();
        $filter = $this->filter($request, BusinessDate::today(), BusinessDate::today());
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $status = in_array($request->query('status'), AttendanceStatus::ALL, true) ? $request->query('status') : '';
        $review = $request->boolean('review');
        [$days, $problem] = $this->attempt(fn () => $recap->rows($user, $filter)['days']);

        $rows = collect($days)
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->when($review, fn ($c) => $c->filter(fn ($d) => $d['record']?->needs_review === true))
            ->when($search !== '', fn ($c) => $c->filter(fn ($d) => str_contains(mb_strtolower($d['employee']->full_name.' '.$d['employee']->employee_number), $search)))
            ->values();
        $page = max(1, (int) $request->query('page', 1));
        $paged = new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('att::index', $this->choices($user) + [
            'rows' => $paged, 'filter' => $filter, 'search' => $request->query('search', ''), 'status' => $status, 'review' => $review, 'problem' => $problem,
            'canReview' => Access::allows('ATT.review'),
        ]);
    }

    public function show(Request $request, AttendanceRecord $record, AttendanceStatus $status)
    {
        Gate::forUser($request->user())->authorize('ATT.view', $record);
        $record->load(['employee', 'site', 'project', 'events']);

        return view('att::show', [
            'record' => $record, 'status' => $status->of($record), 'late' => $status->lateMinutes($record), 'worked' => $status->workedMinutes($record),
            'canReview' => in_array($record->state, ['open', 'complete'], true) && $this->access->allowsAny($request->user(), AttendanceAccess::REVIEW, $record),
            'corrections' => AttendanceCorrection::query()->where('employee_id', $record->employee_id)->whereDate('work_date', $record->work_date)->orderByDesc('id')->get(),
            'actors' => User::query()->whereIn('id', collect([$record->reviewed_by])->filter())->pluck('name', 'id'),
        ]);
    }

    public function review(Request $request, ReviewAttendance $review): RedirectResponse
    {
        $data = $request->validate(['records' => ['nullable', 'array', 'max:200'], 'records.*' => ['required', 'string', 'size:64'], 'decision' => ['required', 'in:validate,reject'],
            'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100'], 'back' => ['nullable', 'string', 'max:500']]);
        $items = $data['records'] ?? [];

        // Diperiksa di sini agar di luar scope tetap 404, bukan pesan penolakan pada halaman.
        AttendanceRecord::query()->whereIn('id', array_keys($items))->get()->each(fn (AttendanceRecord $r) => $this->access->authorizeAny($request->user(), AttendanceAccess::REVIEW, $r));

        return $this->act(fn () => $review->handle($request->user(), $items, $data['decision'], $data['note'] ?? null, $data['key']), 'att::att.ui.reviewed_ok');
    }

    public function recap(Request $request, RecapReader $recap)
    {
        $user = $request->user();
        $filter = $this->filter($request, BusinessDate::now()->startOfMonth()->toDateString(), BusinessDate::today());
        [$result, $problem] = $this->attempt(fn () => $recap->rows($user, $filter));

        return view('att::recap', $this->choices($user) + ['employees' => $result['employees'] ?? [], 'filter' => $filter, 'problem' => $problem, 'canExport' => Access::allows('ATT.export')]);
    }

    public function export(Request $request, ExportAttendance $export)
    {
        $filter = $this->filter($request, BusinessDate::today(), BusinessDate::today());
        $lines = $export->handle($request->user(), $filter);

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');

            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }

            fclose($out);
        }, 'attendance-'.$filter['from'].'-'.$filter['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function filter(Request $request, string $from, string $to): array
    {
        $text = fn (string $key, string $default) => is_string($request->query($key)) && $request->query($key) !== '' ? $request->query($key) : $default;

        return ['from' => $text('from', $from), 'to' => $text('to', $to), 'site_id' => (int) $request->query('site', 0), 'project_id' => (int) $request->query('project', 0)];
    }

    /** @return array{0: mixed, 1: ?string} */
    private function attempt(callable $call): array
    {
        try {
            return [$call(), null];
        } catch (ValidationException $e) {
            return [[], collect($e->errors())->flatten()->first()];
        }
    }

    /** Pilihan filter hanya dari penempatan yang boleh dilihat. @return array<string, mixed> */
    private function choices(User $user): array
    {
        $visible = fn () => $this->scope->placements($user, AttendanceAccess::VIEW);

        return [
            'siteFilter' => Site::query()->whereIn('id', $visible()->select('assignments.site_id'))->orderBy('name')->pluck('name', 'id'),
            'projectFilter' => Project::query()->whereIn('id', $visible()->select('assignments.project_id'))->orderBy('name')->pluck('name', 'id'),
        ];
    }
}
