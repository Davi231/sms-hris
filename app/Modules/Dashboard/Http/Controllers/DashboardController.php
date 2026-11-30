<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\DashboardMetrics;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** DASH-001/003/004: ringkasan sesuai scope, drill-down dengan filter yang sama, dan ekspor. */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    public function drill(Request $request, string $metric)
    {
        abort_unless(in_array($metric, DashboardMetrics::METRICS, true), 404);
        $filters = $this->metrics->filters($request->query());
        $rows = $this->rows($metric, $request, ['DASH.view', 'DASH.drill_down'], $filters)->paginate(25)->withPath($request->url())->appends($request->query());

        return view('dash::drill', ['metric' => $metric, 'filters' => $filters, 'rows' => $rows, 'cells' => $rows->getCollection()->map(fn (Model $m) => $this->cells($metric, $m)),
            'columns' => $this->columns($metric), 'canExport' => $request->user()->can('DASH.export')]);
    }

    public function export(Request $request, string $metric, AuditLogger $audit)
    {
        abort_unless(in_array($metric, DashboardMetrics::METRICS, true), 404);
        $filters = $this->metrics->filters($request->query());
        $rows = $this->rows($metric, $request, ['DASH.view', 'DASH.export'], $filters)->limit(Csv::MAX_ROWS)->get();
        $audit->record('dash.exported', actor: $request->user(), critical: true, metadata: ['metric' => $metric, 'filters' => $filters, 'rows' => $rows->count()]);
        $columns = $this->columns($metric);

        return response()->streamDownload(function () use ($rows, $columns, $metric) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns, ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => Csv::cell($v), $this->cells($metric, $row)), ',', '"', '');
            }

            fclose($out);
        }, $metric.'-'.$filters['date'].'.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    /** @param list<string> $permissions */
    private function rows(string $metric, Request $request, array $permissions, array $filters): Builder
    {
        $query = $this->metrics->query($metric, $request->user(), $permissions, $filters);

        return match ($metric) {
            'employees' => $query->orderBy('full_name')->orderBy('id'),
            'sites', 'projects' => $query->orderBy('code'),
            default => $query->with(['site'])->orderBy('employee_id'),
        };
    }

    /** @return list<string> */
    private function columns(string $metric): array
    {
        return match ($metric) {
            'employees' => ['number', 'name'],
            'sites', 'projects' => ['code', 'name'],
            default => ['number', 'name', 'site', 'shift'],
        };
    }

    /** @return list<string> */
    private function cells(string $metric, Model $row): array
    {
        return match ($metric) {
            'employees' => [(string) $row->employee_number, (string) $row->full_name],
            'sites', 'projects' => [(string) $row->code, (string) $row->name],
            default => $this->shiftCells($row),
        };
    }

    /** @return list<string> */
    private function shiftCells(Model $row): array
    {
        $employee = Employee::query()->find($row->employee_id);

        return [(string) $employee?->employee_number, (string) $employee?->full_name, (string) $row->site?->name, (string) $row->shift_code];
    }
}
