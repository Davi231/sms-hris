<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Melepas site dari proyek = menonaktifkan tautan (histori tetap). Ditolak selama kuota aktif/menunggu approval atau penempatan yang belum selesai masih memakai site itu. */
class UnlinkProjectSite
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly ProjectIntegrations $integrations) {}

    public function handle(User $actor, Project $project, int $siteId, string $idempotencyKey): ?ProjectSite
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        $result = null;

        $this->once('pro.site.unlink.'.$idempotencyKey, function () use ($actor, $project, $siteId, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            $link = ProjectSite::query()->where('project_id', $locked->id)->where('site_id', $siteId)->where('is_active', true)->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.site_not_linked')]);

            if (ProjectQuota::query()->where('project_id', $locked->id)->where('site_id', $siteId)->whereIn('status', ['active', 'in_review'])->exists()) {
                throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.site_has_quota')]);
            }

            if ($this->integrations->siteUsage($locked->id, $siteId) > 0) {
                throw ValidationException::withMessages(['site_id' => __('pro::pro.errors.site_has_assignments')]);
            }

            $link->update(['is_active' => false, 'unlinked_at' => now()]);
            ProjectChange::create(['project_id' => $locked->id, 'kind' => 'site', 'summary' => ['site_id' => $siteId, 'action' => 'unlinked'], 'actor_id' => $actor->getKey()]);
            $this->audit->record('project.site.unlinked', actor: $actor, object: $locked, critical: true, metadata: ['site' => $siteId]);

            $result = $link->fresh();
        });

        return $result;
    }
}
