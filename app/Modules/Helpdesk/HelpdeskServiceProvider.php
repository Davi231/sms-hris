<?php

namespace App\Modules\Helpdesk;

use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

class HelpdeskServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'hlp';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Kalender SLA dan batas buka kembali belum diputuskan. TODO-DEC-07
            'hlp.sla_work_days' => ['value' => [1, 2, 3, 4, 5, 6, 7], 'dec' => 'DEC-07', 'note' => 'Hari layanan untuk SLA (1 = Senin ... 7 = Minggu)', 'type' => 'int_list', 'critical' => true],
            'hlp.sla_day_start' => ['value' => 0, 'dec' => 'DEC-07', 'note' => 'Jam mulai layanan (0-23, WIB)', 'min' => 0, 'max' => 23, 'critical' => true],
            'hlp.sla_day_end' => ['value' => 24, 'dec' => 'DEC-07', 'note' => 'Jam akhir layanan (1-24, WIB)', 'min' => 1, 'max' => 24, 'critical' => true],
            'hlp.reopen_days' => ['value' => null, 'dec' => 'DEC-07', 'note' => 'Batas hari membuka kembali tiket selesai; kosong = tanpa batas', 'type' => 'int_nullable', 'min' => 1, 'max' => 365, 'critical' => true],
        ]));
    }

    protected function bootModule(): void
    {
        Artisan::command('hlp:escalate', function () {
            $this->info(app(TicketEscalation::class)->run().' tiket dieskalasi');
        })->purpose('Eskalasi tiket yang melewati SLA');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('hlp:escalate')->hourly());
    }
}
