<?php

namespace App\Modules\Project;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Organization\OrgReferences;
use App\Modules\Project\Listeners\ApplyProjectOutcome;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ProjectServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'pro';
    }

    public function register(): void
    {
        $this->app->singleton(ProjectIntegrations::class);
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('pro.project');
            $types->register('pro.quota');
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyProjectOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyProjectOutcome::class, 'finalized']);

        // CLI: proyek berjalan (Active/Closing) klien, ringkasannya, dan scope proyek -> klien.
        $clients = $this->app->make(ClientIntegrations::class);
        $clients->registerProjects(fn (int $clientId) => Project::query()->where('client_id', $clientId)->whereIn('status', Project::RUNNING)->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->all());
        $clients->registerSummary('projects_active', fn (int $clientId) => Project::query()->where('client_id', $clientId)->whereIn('status', Project::RUNNING)->count());
        $clients->registerProjectsUsingSites(fn (array $siteIds) => ProjectSite::query()->whereIn('site_id', $siteIds)->where('is_active', true)->pluck('project_id')->map(fn ($id) => (int) $id)->all());
        $clients->registerScope(
            fn (int $clientId) => ['project' => Project::query()->where('client_id', $clientId)->pluck('id')->all()],
            fn (string $type, int $ref) => $type === 'project' ? Project::query()->whereKey($ref)->pluck('client_id')->all() : [],
        );

        // EX-ORG: posisi yang dipakai kuota proyek (aktif/menunggu approval, proyek belum Closed) tidak boleh dinonaktifkan.
        $this->app->make(OrgReferences::class)->register('position', fn (int $id) => ProjectQuota::query()->where('position_id', $id)->whereIn('status', ['active', 'in_review'])
            ->whereIn('project_id', Project::query()->where('status', '!=', 'closed')->select('id'))->count());
    }
}
