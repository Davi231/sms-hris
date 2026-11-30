<?php

namespace App\Modules\Approval\Events;

use App\Modules\Approval\Models\ApprovalRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Dikirim DI DALAM transaksi pengajuan: modul domain menerapkan statusnya (mis. In Review) secara atomik. */
class ApprovalSubmitted
{
    use Dispatchable;

    public function __construct(public readonly ApprovalRequest $request) {}
}
