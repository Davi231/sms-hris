<?php

namespace App\Modules\Organization;

use App\Models\User;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Carbon\CarbonInterface;

/**
 * Unit yang boleh dilihat pengguna pada bagan dan daftar (ORG.view). Per penugasan: company = semua; unit = unit itu beserta turunannya
 * (TODO-DEC-01); tipe scope lain tidak berlaku untuk struktur organisasi. null = tanpa batas.
 */
class OrgScope
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly OrgGraph $graph) {}

    /** @return list<int>|null */
    public function visibleUnitIds(User $user, CarbonInterface $on, string $permission = 'ORG.view'): ?array
    {
        $ids = [];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return null;
                }

                if ($scope['type'] === ScopeType::Unit && $scope['ref'] !== null) {
                    $ids = array_merge($ids, [$scope['ref']], $this->graph->descendants($scope['ref'], $on));
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
