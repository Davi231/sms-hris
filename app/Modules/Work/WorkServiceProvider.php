<?php

namespace App\Modules\Work;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Work\Listeners\ApplyWorkOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class WorkServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'wrk';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara disetujui pemilik proyek 2026-11-29. TODO-DEC-03
            'wrk.backdate_max_days' => ['value' => 1, 'dec' => 'DEC-03', 'note' => 'Laporan boleh dibuat sampai sekian hari sesudah tanggal kerjanya', 'min' => 0, 'max' => 31, 'critical' => true],
            'wrk.photo_max_kb' => ['value' => 5120, 'dec' => 'DEC-03', 'note' => 'Ukuran terbesar satu foto laporan (KB)', 'min' => 100, 'max' => 20480],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('wrk.report'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyWorkOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyWorkOutcome::class, 'finalized']);
    }
}
