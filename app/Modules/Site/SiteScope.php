<?php

namespace App\Modules\Site;

use App\Models\User;
use App\Modules\Project\Models\ProjectSite;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR site pada scope penugasan yang memberi permission itu: company = semua; region/site = miliknya; project = site tertaut aktif.
 * Tipe scope lain tidak berlaku (default deny).
 */
class SiteScope
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    public function apply(Builder $query, User $user, string $permission): Builder
    {
        return $this->restrict($query, $user, [$permission], includeProjects: true);
    }

    /** Site yang boleh ditautkan pengguna ke proyek: hanya lewat scope company, wilayah, atau site (mencegah perluasan hak lewat tautan). */
    public function linkable(Builder $query, User $user): Builder
    {
        return $this->restrict($query, $user, ['SITE.view', 'SITE.manage'], includeProjects: false);
    }

    /** @param list<string> $permissions */
    private function restrict(Builder $query, User $user, array $permissions, bool $includeProjects): Builder
    {
        $sites = $regions = $projects = [];

        foreach ($permissions as $permission) {
            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                foreach ($grant->scopes as $scope) {
                    if ($scope['type'] === ScopeType::Company) {
                        return $query;
                    }

                    if ($scope['ref'] === null) {
                        continue;
                    }

                    match ($scope['type']) {
                        ScopeType::Site => $sites[] = $scope['ref'],
                        ScopeType::Region => $regions[] = $scope['ref'],
                        ScopeType::Project => $projects[] = $scope['ref'],
                        default => null,
                    };
                }
            }
        }

        $projects = $includeProjects ? $projects : [];

        if ($sites === [] && $regions === [] && $projects === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($sites, $regions, $projects) {
            $q->whereIn('sites.id', $sites)->orWhereIn('sites.region_id', $regions);

            if ($projects !== []) {
                $q->orWhereIn('sites.id', ProjectSite::query()->whereIn('project_id', $projects)->where('is_active', true)->select('site_id'));
            }
        });
    }
}
