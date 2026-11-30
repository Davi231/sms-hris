<?php

namespace App\Modules\Contract;

use App\Models\User;
use App\Modules\Contract\Models\Contract;
use App\Modules\Employee\Models\Employee;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use App\Support\Scope\SimulatedResource;
use Illuminate\Validation\ValidationException;

/**
 * Sasaran izin CTR dan hak baca isi: template yang memuat gaji atau NIK hanya untuk pemegang grant field-nya (PRD aturan 1, DEC-08).
 * Karyawan selalu boleh membaca kontraknya sendiri.
 */
class ContractAccess
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly EmployeeRecordScope $employees, private readonly MergeData $merge) {}

    public function company(): ScopedResource
    {
        return new SimulatedResource([]);
    }

    public function employee(Employee $employee, string $on): ScopedResource
    {
        $placement = $this->merge->placement($employee, $on);

        return new SimulatedResource($this->employees->attributes($employee, $placement?->project_id, $placement?->site_id));
    }

    public function fieldsAllowed(User $actor, string $permission, ScopedResource $subject, string $body): bool
    {
        foreach (MergeData::used($body) as $key) {
            $field = MergeData::SENSITIVE[$key] ?? null;

            if ($field !== null && ! $this->evaluator->decide($actor, $permission, new SimulatedResource($subject->scopeAttributes()), null, ['field' => $field, 'level' => 'view'])->allowed) {
                return false;
            }
        }

        return true;
    }

    public function seesBody(User $actor, Contract $contract): bool
    {
        return $contract->employee->user_id === $actor->getKey() || $this->fieldsAllowed($actor, 'CTR.view', $contract, $contract->templateVersion->body);
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('ctr::ctr.errors.'.$key, $replace)]);
    }
}
