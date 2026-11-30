<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitProject;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Database\Seeders\ProjectSeeder;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Site\Models\Site;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;

/** Pembantu test PRO: layanan + workflow dari seeder, klien aktif, proyek aktif, kuota disahkan, dan site. */
final class ProjectFixtures
{
    public static function boot(): void
    {
        OrgFixtures::boot();
        ClientFixtures::boot();
        (new ProjectSeeder)->run();
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PRO.view', 'PRO.manage', 'SITE.view'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PRO.view', 'PRO.review'], $scopes);
    }

    public static function service(string $code = 'CLEANING_SERVICE'): int
    {
        return ServiceType::query()->where('code', $code)->value('id');
    }

    /** @return array<string, mixed> */
    public static function data(array $override = []): array
    {
        return $override + ['code' => 'PRJ'.random_int(1000, 99999), 'name' => 'Proyek Contoh', 'client_id' => $override['client_id'] ?? ClientFixtures::active()->id, 'service_type_id' => self::service(),
            'start_date' => BusinessDate::today(), 'end_date' => BusinessDate::now()->addYear()->toDateString()];
    }

    public static function draft(?User $actor = null, array $override = []): Project
    {
        return app(SaveProject::class)->handle($actor ?? self::manager(), null, self::data($override), 'pj-'.uniqid());
    }

    public static function active(?User $actor = null, array $override = []): Project
    {
        $actor ??= self::manager();
        $project = self::draft($actor, $override);
        $request = app(SubmitProject::class)->handle($actor, $project, 'sp-'.uniqid());
        app(ApprovalEngine::class)->decide($request, self::reviewer(), 'approve', null, 'ap-'.uniqid());

        return $project->fresh();
    }

    public static function client(array $data = []): Client
    {
        return ClientFixtures::active(null, $data);
    }

    /** @return int id jabatan aktif */
    public static function position(string $code = 'GUARD'): int
    {
        return OrgFixtures::position($code, OrgFixtures::unit('U'.$code)->id)->id;
    }

    public static function quota(Project $project, int $position, int $quota, ?string $from = null, ?int $site = null, ?User $actor = null): ?ProjectQuota
    {
        $actor ??= self::manager();
        $row = app(SaveQuota::class)->handle($actor, $project, $position, $site, $quota, $from ?? BusinessDate::today(), null, 'q-'.uniqid());
        $request = app(SubmitQuota::class)->handle($actor, $row, 'sq-'.uniqid());
        app(ApprovalEngine::class)->decide($request, self::reviewer(), 'approve', null, 'aq-'.uniqid());

        return $row->fresh();
    }

    /** Membuat site dengan ID tertentu (aktif kecuali dinyatakan lain). @param array<int, array{name: string, active?: bool}> $sites */
    public static function sites(array $sites): void
    {
        foreach ($sites as $id => $site) {
            Site::create(['id' => $id, 'code' => 'SITE'.$id, 'name' => $site['name'], 'address' => 'Alamat contoh', 'timezone' => 'Asia/Jakarta', 'status' => ($site['active'] ?? true) ? 'active' : 'inactive']);
        }
    }
}
