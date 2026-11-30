<?php

namespace App\Modules\Employee;

use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeBankAccount;
use Carbon\CarbonInterface;

/**
 * Pintu baca rekening untuk PAY (UAT-EMP: perubahan rekening yang masih pending TIDAK masuk payroll). Hanya rekening yang sudah
 * disetujui dan berlaku pada tanggal itu; perubahan yang menunggu approval tidak ada di tabel ini. Payroll menyimpan snapshot hasilnya.
 */
class EmployeeBankReader
{
    public function activeOn(Employee|int $employee, CarbonInterface $on): ?EmployeeBankAccount
    {
        return EmployeeBankAccount::query()->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('version')->first();
    }
}
