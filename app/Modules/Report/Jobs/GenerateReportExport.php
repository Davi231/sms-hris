<?php

namespace App\Modules\Report\Jobs;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Report\Models\ReportExport;
use App\Modules\Report\ReportAccess;
use App\Modules\Report\ReportBuilder;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** RPT-004: berkas disusun di antrean dengan hak pemohon SAAT dijalankan; hak yang sudah dicabut membuat ekspor gagal. */
class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $exportId) {}

    public function handle(ReportBuilder $builder, ReportAccess $access, Parameters $parameters, AuditLogger $audit): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null || $export->status !== 'queued') {
            return;
        }

        $path = null;

        try {
            $user = User::query()->find($export->user_id);

            if ($user === null || ! $user->isActive() || ! $access->allows($user, 'RPT.export') || $access->fingerprint($user) !== $export->scope_hash) {
                $export->update(['status' => 'failed']);

                return;
            }

            $report = $builder->build($export->type, $user, ['RPT.view', 'RPT.export'], $export->filters);
            $out = fopen('php://temp', 'w+');
            fputcsv($out, array_map(fn (string $c) => __('rpt::rpt.column.'.$c), $report['columns']), ',', '"', '');

            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(fn (string $c) => Csv::cell($row[$c] === null ? __('common.ui.unavailable') : $row[$c]), $report['columns']), ',', '"', '');
            }

            rewind($out);
            $path = 'exports/'.now()->format('Y/m').'/'.Str::ulid().'.csv';
            Storage::disk('report')->put($path, (string) stream_get_contents($out));
            fclose($out);
            $export->update(['status' => 'ready', 'path' => $path, 'row_count' => $report['rows']->count(), 'expires_at' => now()->addHours((int) $parameters->get('rpt.export_ttl_hours'))]); // TODO-DEC-08
            $audit->record('rpt.export.generated', actor: $user, object: $export, critical: true, metadata: ['type' => $export->type, 'filters' => $export->filters, 'rows' => $report['rows']->count()]);
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('report')->delete($path);
            }

            $export->update(['status' => 'failed', 'path' => null]);
            report($e);
        }
    }
}
