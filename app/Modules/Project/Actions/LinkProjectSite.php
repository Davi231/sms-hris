<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PRO-003: menautkan site ke proyek (relasi eksplisit; satu site boleh dipakai banyak proyek). Butuh direktori site (modul SITE); selama belum ada,
 * data site "belum tersedia" dan penautan ditolak. Site harus ada, aktif, dan dapat diakses pengguna. Proyek Closing/Closed tidak menerima site baru.
 */
class LinkProjectSite
{
    use Idempotent;

    public function __construct(private readonly ProjectIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Project $project, int $siteId, string $idempotencyKey): ?ProjectSite
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        $result = null;

        $this->once('pro.site.link.'.$idempotencyKey, function () use ($actor, $project, $siteId, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $directory = $this->integrations->siteDirectory() ?? throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.sites_unavailable')]);

            if (! in_array($locked->status, ['draft', 'returned', 'active'], true)) {
                throw ValidationException::withMessages(['project' => __('pro::pro.errors.project_locked')]);
            }

            // Site di luar akses pengguna diperlakukan sama dengan site yang tidak ada (tidak membocorkan keberadaannya).
            if (! $directory->exists($siteId) || ! $directory->isActive($siteId, BusinessDate::now()) || ! $directory->canLink($actor, $siteId)) {
                throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.site_invalid')]);
            }

            $link = ProjectSite::query()->where('project_id', $locked->id)->where('site_id', $siteId)->lockForUpdate()->first();

            if ($link?->is_active) {
                throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.site_linked')]);
            }

            $link = $link ?? new ProjectSite(['project_id' => $locked->id, 'site_id' => $siteId]);
            $link->fill(['is_active' => true, 'linked_by' => $actor->getKey(), 'linked_at' => now(), 'unlinked_at' => null])->save();

            ProjectChange::create(['project_id' => $locked->id, 'kind' => 'site', 'summary' => ['site_id' => $siteId, 'action' => 'linked'], 'actor_id' => $actor->getKey()]);
            $this->audit->record('project.site.linked', actor: $actor, object: $locked, critical: true, metadata: ['site' => $siteId]);

            $result = $link->fresh();
        });

        return $result;
    }
}
