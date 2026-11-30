<?php

namespace App\Modules\Work;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Aksi karyawan atas laporannya sendiri: izin WRK.submit scope own dan akun terhubung ke karyawan aktif. Kunci karyawan = induk. */
class ReportAccess
{
    public function authorizeOwn(User $actor): void
    {
        Gate::forUser($actor)->authorize('WRK.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
    }

    /** Dipanggil di dalam transaksi: kunci induk lebih dulu (docs/konvensi.md). */
    public function lockEmployee(User $actor): Employee
    {
        $employee = Employee::query()->where('user_id', $actor->getKey())->lockForUpdate()->first();

        if ($employee?->status !== 'active') {
            WorkRules::fail('report', 'employee');
        }

        return $employee;
    }
}
