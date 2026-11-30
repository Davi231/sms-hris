<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeNumbers;
use App\Modules\Employee\EmployeeRules;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeEmployment;
use App\Modules\Employee\SensitiveData;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * EMP-002: employee baru sebagai DRAF dengan nomor unik dan hubungan kerja awal (unit + jabatan dari ORG). Duplikat NIK ditolak (satu ID per
 * orang). Idempotent, sehingga konversi kandidat (ATS) yang diulang menghasilkan satu employee.
 */
class CreateEmployee
{
    use Idempotent;

    public function __construct(
        private readonly EmployeeRules $rules, private readonly EmployeeNumbers $numbers, private readonly SensitiveData $sensitive, private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  full_name wajib; nik, birth_date, birth_place, gender, phone, personal_email, address, emergency_*, join_date opsional
     * @param  array{unit_id: int, position_id: int, effective_from?: ?string}  $employment
     */
    public function handle(User $actor, array $data, array $employment, string $idempotencyKey): ?Employee
    {
        $unitId = (int) ($employment['unit_id'] ?? 0);
        $positionId = (int) ($employment['position_id'] ?? 0);

        Gate::forUser($actor)->authorize('EMP.create', new SimulatedResource(['unit' => [$unitId]], $actor->getKey(), 'draft'));

        $fields = $this->rules->normalize($data);
        $from = Carbon::parse($employment['effective_from'] ?? $fields['join_date'] ?? BusinessDate::today())->startOfDay();

        if (! array_key_exists('full_name', $fields)) {
            throw ValidationException::withMessages(['full_name' => __('emp::emp.errors.full_name')]);
        }

        $result = null;

        $this->once('emp.create.'.$idempotencyKey, function () use ($actor, $fields, $unitId, $positionId, $from, &$result) {
            $this->rules->assertEmployment($unitId, $positionId, $from);
            $this->rules->assertNikUnique($fields['nik'] ?? null);

            $employee = Employee::create($this->columns($fields) + ['employee_number' => $this->numbers->next(), 'status' => 'draft', 'created_by' => $actor->getKey()]);
            EmployeeEmployment::create(['employee_id' => $employee->id, 'version' => 1, 'unit_id' => $unitId, 'position_id' => $positionId, 'effective_from' => $from->toDateString(), 'created_by' => $actor->getKey()]);

            $this->audit->record('employee.created', actor: $actor, object: $employee, critical: true, metadata: ['number' => $employee->employee_number, 'unit' => $unitId, 'position' => $positionId]);

            $result = $employee->fresh();
        });

        return $result;
    }

    /** Kolom tabel dari nilai yang sudah dinormalkan (NIK dienkripsi + hash buta + masking). @return array<string, mixed> */
    public function columns(array $fields): array
    {
        if (array_key_exists('nik', $fields)) {
            $nik = $fields['nik'];
            unset($fields['nik']);
            $fields += $nik === null
                ? ['nik_enc' => null, 'nik_hash' => null, 'nik_masked' => null]
                : ['nik_enc' => $this->sensitive->encrypt($nik), 'nik_hash' => $this->sensitive->blindIndex($nik), 'nik_masked' => $this->sensitive->maskNik($nik)];
        }

        return $fields;
    }
}
