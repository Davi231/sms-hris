<?php

namespace App\Modules\Assignment;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Pencarian employee untuk penempatan baru: hanya lewat NOMOR PERSIS, hanya yang Active, dibatasi per menit, dan setiap pencarian diaudit.
 * Pelaku tidak perlu EMP.view; pemanggil hanya boleh menampilkan nama dan nomor. Nomor berurutan, jadi pembatasan dan audit adalah pengamannya.
 * TODO-DEC-08: cara memilih employee (keputusan pemilik proyek 2026-11-26).
 */
class EmployeeLookup
{
    public function __construct(private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    public function find(User $actor, string $number): Employee
    {
        Gate::forUser($actor)->authorize('ASN.manage');

        $key = 'asn.lookup.'.$actor->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) $this->parameters->get('asn.lookup_per_minute'))) { // TODO-DEC-08
            throw ValidationException::withMessages(['employee_number' => __('asn::asn.errors.throttled', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        RateLimiter::hit($key, 60);
        $number = mb_substr(mb_strtoupper(trim($number)), 0, 30);
        $employee = $number === '' ? null : Employee::query()->whereRaw('upper(employee_number) = ?', [$number])->where('status', 'active')->first();
        $this->audit->record('assignment.employee.looked_up', actor: $actor, object: $employee, metadata: ['number' => $number, 'found' => $employee !== null]);

        // Pesan sama untuk "tidak ada" dan "tidak aktif".
        return $employee ?? throw ValidationException::withMessages(['employee_number' => __('asn::asn.errors.lookup')]);
    }
}
