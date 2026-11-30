<?php

namespace App\Modules\Payroll\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Pembayaran gaji dicatat; modul lain (reimbursement) mengikuti. Dikirim di dalam transaksi pencatatan. */
class PaymentsRecorded
{
    use Dispatchable;

    /** @param list<int> $employeeIds */
    public function __construct(public readonly int $periodId, public readonly array $employeeIds, public readonly string $reference, public readonly int $actorId) {}
}
