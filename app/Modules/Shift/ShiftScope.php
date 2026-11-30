<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR pada scope penugasan yang memberi salah satu izin: company = semua; project/site/region = miliknya. Lainnya ditolak.
 * Kueri sasaran harus punya kolom project_id dan site_id (penempatan, jadwal, koreksi).
 */
class ShiftScope
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @param string|list<string> $permissions */
    public function apply(Builder $query, User $user, string|array $permissions): Builder
    {
        $refs = $this->refs($user, (array) $permissions);

        if ($refs === null) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $q) use ($refs, $table) {
            $q->whereRaw('1 = 0')->orWhereIn("{$table}.project_id", $refs['project'])->orWhereIn("{$table}.site_id", $refs['site'])
                ->orWhereIn("{$table}.site_id", Site::query()->whereIn('region_id', $refs['region'])->select('id'));
        });
    }

    /** Penempatan yang jadwalnya boleh dijangkau. @param string|list<string> $permissions */
    public function placements(User $user, string|array $permissions): Builder
    {
        return $this->apply(Assignment::query()->whereNull('assignments.cancelled_at'), $user, $permissions);
    }

    /** Master site yang boleh dilihat: yang berlaku untuk semua site, ditambah site dalam jangkauan (juga site proyek dalam scope). */
    public function masters(Builder $query, User $user, array $permissions): Builder
    {
        $refs = $this->refs($user, $permissions);

        if ($refs === null) {
            return $query;
        }

        $sites = collect($refs['site'])->merge(Site::query()->whereIn('region_id', $refs['region'])->pluck('id'))
            ->merge(ProjectSite::query()->where('is_active', true)->whereIn('project_id', $refs['project'])->pluck('site_id'))->unique()->values()->all();

        return $query->where(fn (Builder $q) => $q->whereNull('site_id')->orWhereIn('site_id', $sites));
    }

    /** @param list<string> $permissions @return array{project: list<int>, site: list<int>, region: list<int>}|null null = seluruh perusahaan */
    private function refs(User $user, array $permissions): ?array
    {
        $refs = ['project' => [], 'site' => [], 'region' => []];

        foreach ($permissions as $permission) {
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
        }

        return $refs;
    }
}
