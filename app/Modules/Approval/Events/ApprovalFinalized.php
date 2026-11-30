<?php

namespace App\Modules\Approval\Events;

use App\Modules\Approval\Models\ApprovalRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Keputusan final (approved | rejected | returned | cancelled). Listener domain berjalan di dalam transaksi yang sama. */
class ApprovalFinalized
{
    use Dispatchable;

    public function __construct(public readonly ApprovalRequest $request, public readonly string $outcome) {}
}
