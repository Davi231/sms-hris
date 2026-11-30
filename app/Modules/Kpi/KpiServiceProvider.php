<?php

namespace App\Modules\Kpi;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Kpi\Listeners\ApplyKpiOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class KpiServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'kpi';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara disetujui pemilik proyek 2026-11-29. TODO-DEC-03
            'kpi.score_cap' => ['value' => 0, 'dec' => 'DEC-03', 'note' => 'Batas atas skor satu indikator; 0 = tanpa batas', 'min' => 0, 'max' => 1000, 'critical' => true],
            'kpi.display_decimals' => ['value' => 2, 'dec' => 'DEC-03', 'note' => 'Angka di belakang koma saat skor ditampilkan (perhitungan tetap penuh)', 'min' => 0, 'max' => 4],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('kpi.result'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyKpiOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyKpiOutcome::class, 'finalized']);
    }
}
