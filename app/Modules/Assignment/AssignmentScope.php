<?php

namespace App\Modules\Assignment;

use App\Models\User;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR penempatan pada scope penugasan yang memberi permission itu: company = semua; project/site/region = miliknya;
 * unit (hanya untuk ASN.view) = penempatan employee yang unitnya hari ini unit itu. Tipe lain tidak berlaku (default deny).
 */
class AssignmentScope
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly EmployeeEmploymentReader $employments) {}

    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $refs = ['project' => [], 'site' => [], 'region' => [], 'unit' => []];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return $query;
                }

                if ($scope['ref'] !== null && array_key_exists($scope['type']->value, $refs)) {
                    $refs[$scope['type']->value][] = $scope['ref'];
                }
            }
        }

        if ($permission !== 'ASN.view') {
            $refs['unit'] = [];
        }

        return $query->where(function (Builder $q) use ($refs) {
            $q->whereRaw('1 = 0');

            if ($refs['project'] !== []) {
                $q->orWhereIn('assignments.project_id', $refs['project']);
            }

            if ($refs['site'] !== []) {
                $q->orWhereIn('assignments.site_id', $refs['site']);
            }

            if ($refs['region'] !== []) {
                $q->orWhereIn('assignments.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id'));
            }

            if ($refs['unit'] !== []) {
                $q->orWhereIn('assignments.employee_id', $this->employments->employeeIdsWhere('unit_id', $refs['unit'], BusinessDate::now()));
            }
        });
    }
}
