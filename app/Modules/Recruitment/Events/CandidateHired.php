<?php

namespace App\Modules\Recruitment\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Dipakai ONB: kandidat yang disetujui sudah menjadi employee draf (di dalam transaksi). */
class CandidateHired
{
    use Dispatchable;

    public function __construct(public int $applicationId, public int $employeeId, public int $serviceTypeId, public string $startDate, public int $actorId) {}
}
