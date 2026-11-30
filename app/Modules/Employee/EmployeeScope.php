<?php

namespace App\Modules\Employee;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR employee pada scope milik penugasan yang memberi permission itu: company = semua; unit = employee yang unit employment-nya
 * (hari ini) unit itu; own = dirinya; subordinates = bawahan menurut ORG; project/site/region = employee yang ditempatkan di sana hari ini (ASN).
 * Scope lain tidak berlaku (default deny). Unduhan/detail tetap diputuskan per objek oleh AccessEvaluator.
 */
class EmployeeScope
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly OrgGraph $graph, private readonly EmployeeEmploymentReader $employments, private readonly EmployeeIntegrations $integrations) {}

    /** @param Builder<Employee> $query */
    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $units = [];
        $userIds = [];
        $placed = [];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return $query;
                }

                match ($scope['type']) {
                    ScopeType::Unit => $scope['ref'] !== null ? $units[] = $scope['ref'] : null,
                    ScopeType::Own => $userIds[] = $user->getKey(),
                    ScopeType::Subordinates => $userIds = array_merge($userIds, $this->graph->subordinateIds($user->getKey(), BusinessDate::now())),
                    ScopeType::Project, ScopeType::Site, ScopeType::Region => $scope['ref'] !== null ? $placed[$scope['type']->value][] = $scope['ref'] : null,
                    default => null,
                };
            }
        }

        return $query->where(function (Builder $q) use ($units, $userIds, $placed) {
            $q->whereRaw('1 = 0');

            if ($units !== []) {
                $q->orWhereIn('employees.id', $this->employments->employeeIdsWhere('unit_id', $units, BusinessDate::now()));
            }

            if ($userIds !== []) {
                $q->orWhereIn('employees.user_id', array_unique($userIds));
            }

            foreach ($placed as $type => $refs) {
                foreach ($this->integrations->employeeIdQueries($type, $refs) as $ids) {
                    $q->orWhereIn('employees.id', $ids);
                }
            }
        });
    }
}
