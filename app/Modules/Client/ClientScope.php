<?php

namespace App\Modules\Client;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR klien pada scope penugasan yang memberi permission itu: company = semua; project/region = klien yang punya proyek/objek itu
 * menurut penyedia PRO/SITE (ClientIntegrations); tipe scope lain tidak berlaku. Tanpa penyedia, hanya scope company yang melihat klien.
 */
class ClientScope
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly ClientIntegrations $integrations) {}

    /**
     * Jangkauan data proyek di bawah klien untuk permission itu (CLI-004): proyek dari scope proyek, site dari scope wilayah.
     *
     * @return array{projects: list<int>, sites: list<int>}|null null = seluruh perusahaan
     */
    public function reach(User $user, string $permission): ?array
    {
        $reach = ['projects' => [], 'sites' => []];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return null;
                }

                if ($scope['ref'] === null) {
                    continue;
                }

                if ($scope['type'] === ScopeType::Project) {
                    $reach['projects'][] = $scope['ref'];
                } elseif ($scope['type'] === ScopeType::Region) {
                    $reach['sites'] = array_values(array_unique(array_merge($reach['sites'], $this->integrations->sitesInRegion($scope['ref']))));
                }
            }
        }

        return $reach;
    }

    /** @param Builder<Client> $query */
    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $ids = [];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return $query;
                }

                if (in_array($scope['type'], [ScopeType::Project, ScopeType::Region], true) && $scope['ref'] !== null) {
                    $ids = array_merge($ids, $this->integrations->clientIdsForScope($scope['type']->value, $scope['ref']));
                }
            }
        }

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('clients.id', array_unique($ids));
    }
}
