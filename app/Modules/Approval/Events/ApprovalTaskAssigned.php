<?php

namespace App\Modules\Approval\Events;

use App\Modules\Approval\Models\ApprovalRequest;
use Illuminate\Foundation\Events\Dispatchable;

class ApprovalTaskAssigned
{
    use Dispatchable;

    public function __construct(public readonly ApprovalRequest $request, public readonly int $position) {}
}
