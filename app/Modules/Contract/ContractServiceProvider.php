<?php

namespace App\Modules\Contract;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Contract\Listeners\ApplyContractOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

class ContractServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ctr';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara. TODO-DEC-06
            'ctr.number_format' => ['value' => '{seq}/SMS/{type}/{month}/{year}', 'dec' => 'DEC-06', 'note' => 'Format nomor kontrak: {seq} urut per tahun, {type}, {month}, {year}', 'max' => 80, 'critical' => true],
            'ctr.expiry_reminder_days' => ['value' => 30, 'dec' => 'DEC-06', 'note' => 'Pengingat sekian hari sebelum kontrak berakhir', 'min' => 1, 'max' => 365],
        ]));
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('ctr.template');
            $types->register('ctr.contract');
        });
    }

    protected function bootModule(): void
    {
        Artisan::command('ctr:remind', function () {
            $this->info(app(ContractReminders::class)->run().' pengingat');
        })->purpose('Pengingat kontrak yang akan berakhir');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('ctr:remind')->dailyAt('01:00'));
        Event::listen(ApprovalSubmitted::class, [ApplyContractOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyContractOutcome::class, 'finalized']);
    }
}
