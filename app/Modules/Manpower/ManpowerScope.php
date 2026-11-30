<?php

namespace App\Modules\Manpower;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/** Membatasi DAFTAR permintaan pada scope penugasan yang memberi permission itu: company = semua; project/site/region = miliknya. Lainnya ditolak. */
class ManpowerScope
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $refs = $this->refs($user, $permission);

        if ($refs === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($refs) {
            $q->whereRaw('1 = 0')->orWhereIn('manpower_requests.project_id', $refs['project'])->orWhereIn('manpower_requests.site_id', $refs['site'])
                ->orWhereIn('manpower_requests.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id'));
        });
    }

    /** @return array{project: list<int>, site: list<int>, region: list<int>}|null null = seluruh perusahaan */
    public function refs(User $user, string $permission): ?array
    {
        $refs = ['project' => [], 'site' => [], 'region' => []];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return null;
                }

                if ($scope['ref'] !== null && array_key_exists($scope['type']->value, $refs)) {
                    $refs[$scope['type']->value][] = $scope['ref'];
                }
            }
        }

        return $refs;
    }
}
