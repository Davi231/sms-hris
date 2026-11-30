<?php

namespace App\Modules\Overtime\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Overtime\Actions\ExportOvertime;
use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** OVT-004: pratinjau, buat batch, dan unduh. Batch hanya terlihat bila SELURUH isinya ada dalam scope ekspor pengguna. */
class PayrollExportController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    public function index(Request $request, ExportOvertime $export)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OVT.export');
        $date = function (string $key, string $default) use ($request) {
            try {
                return $request->query($key) ? ShiftRules::date($request->query($key), $key) : $default;
            } catch (ValidationException) {
                return $default;
            }
        };
        [$from, $to] = [$date('from', BusinessDate::now()->startOfMonth()->toDateString()), $date('to', BusinessDate::today())];
        $pending = $export->pending($user, $from, $to);

        return view('ovt::export', [
            'from' => $from, 'to' => $to, 'count' => (clone $pending)->reorder()->count(), 'minutes' => (int) (clone $pending)->reorder()->sum('verified_minutes'),
            'rows' => (clone $pending)->with('employee')->limit(50)->get(),
            'unfinishedCount' => $export->unfinished($user, $from, $to)->reorder()->count(),
            'unfinished' => $export->unfinished($user, $from, $to)->with('employee')->limit(50)->get(),
            'older' => $export->olderPending($user, $from),
            'batches' => OvertimeExport::query()->whereIn('id', $this->visibleIds($user))->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function store(Request $request, ExportOvertime $export): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('OVT.export');
        $data = $request->validate(['from' => ['required', 'string', 'max:10'], 'to' => ['required', 'string', 'max:10'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $export->handle($request->user(), $data, $data['key']), 'ovt::ovt.ui.exported_ok', route('ovt.export'));
    }

    public function download(Request $request, OvertimeExport $batch, ExportOvertime $export, AuditLogger $audit)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('OVT.export');
        abort_unless($this->visibleIds($user)->contains($batch->id), 404);
        $lines = $export->lines($batch);
        $audit->record('overtime.export.downloaded', actor: $user, object: $batch, critical: true, metadata: ['items' => $batch->item_count]);

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');

            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }

            fclose($out);
        }, 'overtime-batch-'.$batch->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function visibleIds(User $user)
    {
        $inScope = $this->scope->requests(OvertimeRequest::query(), $user, ['OVT.export'])->whereNotNull('export_id')->selectRaw('export_id, count(*) as total')->groupBy('export_id')->pluck('total', 'export_id');

        return OvertimeExport::query()->whereIn('id', $inScope->keys())->get()->filter(fn (OvertimeExport $b) => (int) $inScope[$b->id] === $b->item_count)->pluck('id');
    }
}
