<?php

namespace App\Modules\Offboarding;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Offboarding\Listeners\ApplyOffboardingOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

class OffboardingServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'off';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            'off.checklist' => ['value' => "Serah terima pekerjaan\nPengembalian kartu identitas dan seragam", 'dec' => 'DEC-08', 'note' => 'Butir checklist manual, satu per baris', 'type' => 'string', 'max' => 2000, 'critical' => true], // TODO-DEC-08
        ]));
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('off.request');
        });
    }

    protected function bootModule(): void
    {
        Artisan::command('off:apply', function () {
            $this->info(app(AccessRevocation::class)->runDue().' akses dicabut');
        })->purpose('Cabut akses karyawan yang hari kerja terakhirnya sudah lewat');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('off:apply')->dailyAt('00:10')->timezone(config('hris.business_timezone', 'Asia/Jakarta')));
        Event::listen(ApprovalSubmitted::class, [ApplyOffboardingOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyOffboardingOutcome::class, 'finalized']);
    }
}
