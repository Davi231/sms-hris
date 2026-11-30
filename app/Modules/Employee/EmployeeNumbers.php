<?php

namespace App\Modules\Employee;

use App\Modules\Config\Parameters;
use Illuminate\Support\Facades\DB;

/** Nomor employee unik dari urutan terkunci (aman untuk pembuatan bersamaan). Format = parameter CFG (TODO-DEC-01). */
class EmployeeNumbers
{
    public function __construct(private readonly Parameters $parameters) {}

    /** Harus dipanggil di dalam transaksi pembuat employee. */
    public function next(): string
    {
        $lock = fn () => DB::table('employee_counters')->where('id', 1)->lockForUpdate()->first();
        $row = $lock();

        // Sisipkan hanya bila belum ada: INSERT IGNORE pada baris yang sudah ada mengambil kunci bersama dan memicu deadlock.
        if ($row === null) {
            DB::table('employee_counters')->insertOrIgnore(['id' => 1, 'last_number' => 0]);
            $row = $lock();
        }

        $number = $row->last_number + 1;
        DB::table('employee_counters')->where('id', 1)->update(['last_number' => $number]);

        return $this->format($number);
    }

    public function format(int $number): string
    {
        $prefix = strtoupper((string) $this->parameters->get('emp.number_prefix')); // TODO-DEC-01
        $digits = (int) $this->parameters->get('emp.number_digits');                // TODO-DEC-01

        return $prefix.'-'.str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
    }
}
