<?php

namespace App\Modules\Approval\Events;

use App\Modules\Approval\Models\ApprovalDelegation;
use Illuminate\Foundation\Events\Dispatchable;

class ApprovalDelegationGranted
{
    use Dispatchable;

    public function __construct(public readonly ApprovalDelegation $delegation) {}
}
