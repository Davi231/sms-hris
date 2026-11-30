<?php

namespace App\Modules\Work\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Site\Models\Site;
use App\Modules\Work\Actions\ReviewWorkReport;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\Models\WorkReportPhoto;
use App\Modules\Work\WorkRecap;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** UI-WRK-01 Management: daftar dan rekap, rincian per revisi, review, ekspor. Dibatasi scope; perubahan lewat Action. */
class ReportController extends Controller
{
    use RespondsWithFeedback, ServesPhotos;

    public function index(Request $request, WorkRecap $recap)
    {
        $user = $request->user();
        $filters = $recap->filters($request->query());
        $visible = fn () => $recap->query($user, $recap->filters([]), ['WRK.view']);

        return view('wrk::index', [
            'filters' => $filters,
            'rows' => $recap->query($user, $filters, ['WRK.view'])->with(['employee', 'site', 'templateVersion'])->orderByDesc('work_date')->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query()),
            'counts' => $recap->query($user, $filters, ['WRK.view'], false)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'sites' => Site::query()->whereIn('id', $visible()->select('site_id'))->orderBy('name')->pluck('name', 'id'),
            'templates' => FormTemplate::query()->whereIn('id', $visible()->select('template_id'))->orderBy('code')->pluck('code', 'id'),
            'canExport' => Gate::forUser($user)->allows('WRK.export'),
        ]);
    }

    public function show(Request $request, WorkReport $report)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('WRK.view', $report);
        $report->load(['employee', 'site', 'project', 'templateVersion.fields', 'versions.photos']);
        $shown = $report->versions->firstWhere('revision', (int) $request->query('revision')) ?? $report->versions->last();
        $own = $report->employee->user_id === $user->id;

        return view('wrk::show', [
            'report' => $report, 'shown' => $shown, 'links' => $this->links('wrk.photo', $report, $shown->photos),
            'deciders' => User::withTrashed()->whereIn('id', $report->versions->pluck('decided_by')->filter())->pluck('name', 'id'),
            'canReview' => $report->status() === 'in_review' && ! $own && Gate::forUser($user)->allows('WRK.review', $report),
        ]);
    }

    public function review(Request $request, WorkReport $report, ReviewWorkReport $review): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('WRK.review', $report);
        // Dialog kembalikan dan tolak mengirim alasannya sebagai `reason`.
        $data = $request->validate(['decision' => ['required', 'in:approve,return,reject'], 'note' => ['nullable', 'string', 'max:500'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $review->handle($request->user(), $report, $data['decision'], $data['note'] ?? $data['reason'] ?? null, $data['key'], $version),
            'wrk::wrk.ui.reviewed_ok', route('wrk.show', $report));
    }

    public function export(Request $request, WorkRecap $recap, AuditLogger $audit)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('WRK.export');
        $filters = $recap->filters($request->query());
        $lines = $recap->lines($user, $filters);
        $audit->record('work.report.exported', actor: $user, critical: true, metadata: array_filter($filters) + ['rows' => count($lines) - 1]);

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');

            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }

            fclose($out);
        }, 'work-reports.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function photo(Request $request, WorkReport $report, WorkReportPhoto $photo, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('WRK.view', $report);

        return $this->stream($request, $report, $photo, $audit);
    }
}
