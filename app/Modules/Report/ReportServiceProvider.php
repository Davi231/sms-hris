<?php

namespace App\Modules\Report;

use App\Modules\Config\Parameters;
use App\Modules\Report\Models\ReportExport;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

class ReportServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'rpt';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            'rpt.export_ttl_hours' => ['value' => 24, 'dec' => 'DEC-08', 'note' => 'Umur berkas ekspor laporan (jam)', 'min' => 1, 'max' => 168, 'critical' => true], // TODO-DEC-08
        ]));
    }

    protected function bootModule(): void
    {
        Artisan::command('rpt:prune', function () {
            $count = 0;

            foreach (ReportExport::query()->where('status', 'ready')->where('expires_at', '<=', now())->get() as $export) {
                Storage::disk('report')->delete((string) $export->path); // hanya berkas sementara; baris riwayat tetap ada
                $export->update(['status' => 'expired', 'path' => null]);
                $count++;
            }

            $this->info($count.' berkas ekspor kedaluwarsa dibersihkan');
        })->purpose('Bersihkan berkas ekspor yang kedaluwarsa');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('rpt:prune')->hourly());
    }
}
