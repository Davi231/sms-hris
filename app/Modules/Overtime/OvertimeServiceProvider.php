<?php

namespace App\Modules\Overtime;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Overtime\Listeners\ApplyOvertimeOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class OvertimeServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ovt';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara: 3 hari diusulkan pengembang dan disetujui pemilik proyek 2026-11-29; batas durasi hanya pagar teknis. TODO-DEC-02/04
            'ovt.backdate_max_days' => ['value' => 3, 'dec' => 'DEC-02', 'note' => 'Lembur boleh diajukan sampai sekian hari sesudah tanggalnya', 'min' => 0, 'max' => 60, 'critical' => true],
            'ovt.max_minutes_per_request' => ['value' => 1440, 'dec' => 'DEC-04', 'note' => 'Durasi terpanjang satu pengajuan (menit); batas hukum belum ditetapkan', 'min' => 1, 'max' => 1440, 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('ovt.request'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyOvertimeOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyOvertimeOutcome::class, 'finalized']);
    }
}
