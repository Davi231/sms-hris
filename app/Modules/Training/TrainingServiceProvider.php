<?php

namespace App\Modules\Training;

use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

class TrainingServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'trn';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            'trn.expiry_reminder_days' => ['value' => 30, 'dec' => 'DEC-09', 'note' => 'Peringatan sekian hari sebelum sertifikat berakhir', 'min' => 1, 'max' => 365], // TODO-DEC-09
        ]));
    }

    protected function bootModule(): void
    {
        Artisan::command('trn:remind', function () {
            $this->info(app(TrainingReminders::class)->run().' sertifikat diperiksa');
        })->purpose('Pengingat sertifikat yang akan atau sudah berakhir');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('trn:remind')->dailyAt('01:30'));
    }
}
