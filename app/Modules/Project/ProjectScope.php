<?php

namespace App\Modules\Project;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/** Membatasi DAFTAR proyek pada scope penugasan yang memberi permission itu: company = semua; project = proyek itu; tipe lain tidak berlaku (default deny). */
class ProjectScope
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @param Builder<Project> $query */
    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $ids = [];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return $query;
                }

                if ($scope['type'] === ScopeType::Project && $scope['ref'] !== null) {
                    $ids[] = $scope['ref'];
                }
            }
        }

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('projects.id', array_unique($ids));
    }
}
