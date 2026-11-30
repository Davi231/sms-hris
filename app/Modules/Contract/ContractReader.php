<?php

namespace App\Modules\Contract;

use App\Modules\Contract\Models\Contract;
use App\Support\Time\BusinessDate;

/** Pintu baca untuk ONB: kontrak bertanda tangan yang masih berlaku atau akan berlaku. */
class ContractReader
{
    public function hasSigned(int $employeeId): bool
    {
        return Contract::query()->where('employee_id', $employeeId)->where('status', 'signed')->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', BusinessDate::today()))->exists();
    }
}
