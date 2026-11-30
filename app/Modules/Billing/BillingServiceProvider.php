<?php

namespace App\Modules\Billing;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Billing\Listeners\ApplyInvoiceOutcome;
use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'bil';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            'bil.number_format' => ['value' => 'INV/{seq}/{month}/{year}', 'dec' => 'DEC-09', 'note' => 'Format nomor invoice: {seq} urut per tahun, {month}, {year}', 'type' => 'string', 'max' => 60, 'critical' => true], // TODO-DEC-09
        ]));
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('bil.invoice');
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyInvoiceOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyInvoiceOutcome::class, 'finalized']);
    }
}
