<?php

namespace App\Modules\Reimbursement;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Payroll\Events\PaymentsRecorded;
use App\Modules\Reimbursement\Listeners\ApplyClaimOutcome;
use App\Modules\Reimbursement\Listeners\MarkClaimsPaid;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ReimbursementServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'rei';
    }

    public function register(): void
    {
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('rei.claim');
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyClaimOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyClaimOutcome::class, 'finalized']);
        Event::listen(PaymentsRecorded::class, [MarkClaimsPaid::class, 'handle']);
    }
}
