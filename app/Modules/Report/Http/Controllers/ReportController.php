<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Report\Actions\RequestReportExport;
use App\Modules\Report\Models\ReportExport;
use App\Modules\Report\ReportAccess;
use App\Modules\Report\ReportBuilder;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** UI-RPT-01: pratinjau berfilter, permintaan ekspor, dan unduhan milik sendiri yang diperiksa ulang. */
class ReportController extends Controller
{
    use RespondsWithFeedback;

    private const PREVIEW_ROWS = 50;

    public function __construct(private readonly ReportAccess $access, private readonly ReportBuilder $builder) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $types = $this->access->types($user);
        $type = is_string($request->query('type')) ? $request->query('type') : '';
        // Jenis yang tidak boleh dibuka tidak dibedakan dari yang tidak ada.
        abort_if($type !== '' && ! in_array($type, $types, true), 404);
        $filters = $type === '' ? [] : $this->builder->filters($type, $request->query());
        $report = $type === '' || ($type === 'payroll' && ! $filters['period']) ? null : $this->builder->build($type, $user, ['RPT.view'], $filters);

        return view('rpt::index', [
            'types' => $types, 'type' => $type, 'filters' => $filters, 'report' => $report, 'preview' => $report ? $report['rows']->take(self::PREVIEW_ROWS) : null,
            'options' => $this->builder->options($user), 'periods' => $type === 'payroll' ? $this->access->periods($user, ['RPT.view']) : collect(),
            'canExport' => Gate::forUser($user)->allows('RPT.export'),
            'exports' => ReportExport::query()->where('user_id', $user->getKey())->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function store(Request $request, RequestReportExport $export): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $export->handle($request->user(), $data['type'], $request->all(), $data['key']), 'rpt::rpt.ui.requested_ok', route('rpt.index'));
    }

    /** Akses yang dicabut atau scope yang berubah sejak berkas dibuat menolak unduhan (EX-RPT). */
    public function download(Request $request, ReportExport $export, AuditLogger $audit)
    {
        $user = $request->user();
        abort_unless($export->user_id === (int) $user->getKey(), 404);
        Gate::forUser($user)->authorize('RPT.export');
        abort_unless($this->access->fingerprint($user) === $export->scope_hash, 403, __('rpt::rpt.errors.access_changed'));
        abort_unless($export->isDownloadable() && Storage::disk('report')->exists((string) $export->path), 410, __('rpt::rpt.errors.expired'));
        $audit->record('rpt.export.downloaded', actor: $user, object: $export, critical: true, metadata: ['type' => $export->type]);

        return Storage::disk('report')->download($export->path, $export->type.'-'.$export->created_at->format('Ymd-His').'.csv',
            ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
