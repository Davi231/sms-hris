<?php

namespace App\Modules\Site;

use App\Modules\Client\ClientIntegrations;
use App\Modules\Config\Parameters;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Site\Models\Site;
use App\Support\Module\ModuleServiceProvider;

class SiteServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'site';
    }

    public function register(): void
    {
        $this->app->singleton(SiteIntegrations::class);

        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-02: batas teknis radius geofence; radius per site wajib diisi (tanpa nilai bawaan).
            'site.geofence.radius_min_m' => ['value' => 1, 'dec' => 'DEC-02', 'note' => 'Radius geofence terkecil yang diterima (meter)', 'min' => 1, 'max' => 100000, 'critical' => true],
            'site.geofence.radius_max_m' => ['value' => 100000, 'dec' => 'DEC-02', 'note' => 'Radius geofence terbesar yang diterima (meter)', 'min' => 1, 'max' => 100000, 'critical' => true],
        ]));
    }

    protected function bootModule(): void
    {
        $this->app->make(ProjectIntegrations::class)->registerSiteDirectory($this->app->make(SiteDirectoryAdapter::class));

        $this->app->make(ClientIntegrations::class)->registerRegionSites(fn (int $regionId) => Site::query()->where('region_id', $regionId)->pluck('id')->map(fn ($id) => (int) $id)->all());

        // CLI: scope wilayah -> klien yang proyeknya memakai (tautan aktif) site di wilayah itu.
        $links = fn () => ProjectSite::query()->join('projects', 'projects.id', '=', 'project_sites.project_id')->join('sites', 'sites.id', '=', 'project_sites.site_id')
            ->where('project_sites.is_active', true)->whereNotNull('sites.region_id');
        $this->app->make(ClientIntegrations::class)->registerScope(
            fn (int $clientId) => ['region' => $links()->where('projects.client_id', $clientId)->distinct()->pluck('sites.region_id')->map(fn ($id) => (int) $id)->all()],
            fn (string $type, int $ref) => $type === 'region' ? $links()->where('sites.region_id', $ref)->distinct()->pluck('projects.client_id')->map(fn ($id) => (int) $id)->all() : [],
        );
    }
}
