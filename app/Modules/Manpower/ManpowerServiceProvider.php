<?php

namespace App\Modules\Manpower;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Assignment\AssignmentIntegrations;
use App\Modules\Manpower\Listeners\ApplyManpowerOutcome;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Organization\OrgReferences;
use App\Modules\Project\ProjectIntegrations;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ManpowerServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'man';
    }

    public function register(): void
    {
        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('man.request'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyManpowerOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyManpowerOutcome::class, 'finalized']);

        // Permintaan terbuka (diajukan atau disetujui, belum ditutup) menghalangi penutupan proyek, lepas site, pemendekan periode, dan nonaktif jabatan.
        $open = fn () => ManpowerRequest::query()->whereIn('status', ManpowerRequest::OPEN);
        $projects = $this->app->make(ProjectIntegrations::class);
        $projects->registerBlockers('manpower_requests', fn (int $projectId) => $open()->where('project_id', $projectId)->orderBy('id')->get()
            ->map(fn (ManpowerRequest $r) => ['label' => $r->number()])->all());
        $projects->registerSiteUsage(fn (int $projectId, int $siteId) => $open()->where('project_id', $projectId)->where('site_id', $siteId)->count());
        $projects->registerEndDateGuard(fn (int $projectId, string $end) => $open()->where('project_id', $projectId)->whereDate('target_date', '>', $end)->count());
        $this->app->make(OrgReferences::class)->register('position', fn (int $positionId) => $open()->where('position_id', $positionId)->count());

        // EX-MAN: penempatan yang melampaui kuota butuh izin.
        $this->app->make(AssignmentIntegrations::class)->registerCeiling(fn (...$arguments) => $this->app->make(QuotaCeiling::class)->check(...$arguments));
    }
}
