<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;

/** Pembantu test ASN: slot (proyek aktif + site aktif tertaut + jabatan), employee aktif, dan penempatan. Tanggal mengikuti zona site (WIB). */
final class AssignmentFixtures
{
    public static function boot(): void
    {
        SiteFixtures::boot();
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ASN.view', 'ASN.manage'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ASN.view'], $scopes);
    }

    public static function day(int $plus = 0, string $timezone = 'Asia/Jakarta'): string
    {
        return now($timezone)->addDays($plus)->toDateString();
    }

    public static function employee(array $data = []): Employee
    {
        return EmployeeFixtures::active(null, $data);
    }

    /** @return array{project: Project, site: Site, position: int} */
    public static function slot(array $project = [], array $site = []): array
    {
        $project = ProjectFixtures::active(null, $project);
        $site = SiteFixtures::active(null, $site);
        self::link($project, $site);

        return ['project' => $project, 'site' => $site, 'position' => ProjectFixtures::position('P'.random_int(1000, 999999))];
    }

    public static function link(Project $project, Site $site): void
    {
        ProjectSite::create(['project_id' => $project->id, 'site_id' => $site->id, 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    public static function data(array $slot, ?Employee $employee = null, array $override = []): array
    {
        return $override + ['employee_id' => $employee?->id, 'project_id' => $slot['project']->id, 'site_id' => $slot['site']->id, 'position_id' => $slot['position'],
            'supervisor_user_id' => null, 'location_mode' => 'site', 'start_date' => self::day(), 'end_date' => self::day(90)];
    }

    public static function place(?Employee $employee = null, ?array $slot = null, array $override = [], ?User $actor = null): Assignment
    {
        return app(PlaceEmployee::class)->handle($actor ?? self::manager(), self::data($slot ?? self::slot(), $employee ?? self::employee(), $override), 'pl-'.uniqid());
    }
}
