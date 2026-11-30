<?php

namespace App\Modules\Employee;

use App\Models\User;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeEmployment;
use App\Modules\Organization\OrgGraph;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;

/**
 * Pintu tulis untuk ATS dan ONB (otorisasi sudah dilakukan pemanggil; dipanggil di dalam transaksinya): employee draf dari kandidat,
 * dan aktivasi saat onboarding.
 */
class EmployeeIntake
{
    public function __construct(
        private readonly EmployeeRules $rules, private readonly EmployeeNumbers $numbers, private readonly CreateEmployee $create, private readonly OrgGraph $graph, private readonly AuditLogger $audit,
    ) {}

    /** Unit pemilik jabatan pada tanggal itu; 0 bila jabatan tidak berlaku. */
    public function unitOfPosition(int $positionId, Carbon $on): int
    {
        return (int) ($this->graph->positionsOn($on)->get($positionId)?->unit_id ?? 0);
    }

    public function findSamePerson(string $email, string $phone): ?Employee
    {
        return Employee::query()->where('personal_email', mb_strtolower(trim($email)))->orWhere('phone', trim($phone))->first();
    }

    /** @param array<string, mixed> $data */
    public function createDraft(User $actor, array $data, int $unitId, int $positionId, Carbon $from): Employee
    {
        $fields = $this->rules->normalize($data);
        $this->rules->assertEmployment($unitId, $positionId, $from);
        $employee = Employee::create($this->create->columns($fields) + ['employee_number' => $this->numbers->next(), 'status' => 'draft', 'created_by' => $actor->getKey()]);
        EmployeeEmployment::create(['employee_id' => $employee->id, 'version' => 1, 'unit_id' => $unitId, 'position_id' => $positionId, 'effective_from' => $from->toDateString(), 'created_by' => $actor->getKey()]);
        $this->audit->record('employee.created', actor: $actor, object: $employee, critical: true, metadata: ['number' => $employee->employee_number, 'unit' => $unitId, 'position' => $positionId, 'source' => 'recruitment']);

        return $employee->fresh();
    }

    /** Hanya yang sudah divalidasi (EMP) yang dapat diaktifkan; yang sudah aktif dibiarkan. */
    public function activate(User $actor, Employee $employee): bool
    {
        $locked = Employee::query()->lockForUpdate()->findOrFail($employee->id);

        if ($locked->status === 'active') {
            return true;
        }

        if ($locked->status !== 'validated') {
            return false;
        }

        $locked->update(['status' => 'active', 'activated_at' => now()]);
        $this->audit->record('employee.activated', actor: $actor, object: $locked, critical: true, metadata: ['number' => $locked->employee_number, 'source' => 'onboarding']);

        return true;
    }
}
