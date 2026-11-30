<?php

namespace App\Modules\Payroll;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Payroll\Listeners\ApplyPayrollOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class PayrollServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'pay';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // BELUM DIPUTUSKAN. TODO-DEC-04
            'pay.overtime_hourly_rate' => ['value' => null, 'dec' => 'DEC-04', 'note' => 'Upah lembur per jam (Rp). Kosong = tidak dihitung; karyawan berlembur diblokir sampai diisi komponen koreksi OVERTIME', 'type' => 'int_nullable', 'min' => 0, 'max' => 100000000, 'critical' => true],
            'pay.require_tax' => ['value' => true, 'dec' => 'DEC-04', 'note' => 'Pajak harus tersedia sebelum karyawan dapat dibayar', 'critical' => true],
        ]));
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('pay.run');
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyPayrollOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyPayrollOutcome::class, 'finalized']);
    }
}
