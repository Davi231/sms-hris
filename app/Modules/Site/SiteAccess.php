<?php

namespace App\Modules\Site;

use App\Models\User;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;

/**
 * Objek yang dicek izinnya untuk satu site. Scope proyek:
 *  - melihat: site yang tertaut aktif ke proyek itu;
 *  - mengubah: hanya bila SEMUA proyek pemakai site berada dalam scope proyek pemegang izin (perubahan memengaruhi proyek lain).
 * TODO-DEC-08: aturan akses site per scope proyek.
 */
class SiteAccess
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    public function subject(User $user, Site $site, string $permission): Site
    {
        $linked = ProjectSite::query()->where('site_id', $site->id)->where('is_active', true)->pluck('project_id')->map(fn ($id) => (int) $id)->all();

        if ($permission !== 'SITE.view') {
            $covered = [];

            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                foreach ($grant->scopes as $scope) {
                    if ($scope['type'] === ScopeType::Project && $scope['ref'] !== null) {
                        $covered[] = $scope['ref'];
                    }
                }
            }

            if (array_diff($linked, $covered) !== []) {
                $linked = [];
            }
        }

        return $site->withProjects($linked);
    }
}
