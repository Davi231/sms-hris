<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\Actions\SaveManpowerRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Manpower\Database\Seeders\ManpowerSeeder;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Approval\ApprovalEngine;

/** Pembantu test MAN: slot berkuota, penempatan berjalan, dan permintaan sampai disetujui. */
final class ManpowerFixtures
{
    public static function boot(): void
    {
        AssignmentFixtures::boot();
        (new ManpowerSeeder)->run();
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['MAN.view', 'MAN.manage', 'ASN.view'], $scopes);
    }

    public static function submitter(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['MAN.view', 'MAN.submit', 'ASN.view'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['MAN.view', 'MAN.manage', 'MAN.review', 'ASN.view'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['MAN.view'], $scopes);
    }

    /** Slot dengan kuota disahkan yang berlaku hari ini. $perSite = false: kuota "semua site". @return array{project: mixed, site: mixed, position: int} */
    public static function slot(?int $quota = 10, bool $perSite = true, array $project = [], array $site = []): array
    {
        $slot = AssignmentFixtures::slot($project, $site);

        if ($quota !== null) {
            ProjectFixtures::quota($slot['project'], $slot['position'], $quota, null, $perSite ? $slot['site']->id : null);
        }

        return $slot;
    }

    /** @return list<Assignment> */
    public static function fill(array $slot, int $count, array $override = []): array
    {
        return array_map(fn () => AssignmentFixtures::place(null, $slot, $override + ['overfill_reason' => 'Persiapan test'], self::overfiller()), range(1, $count));
    }

    /** Pelaku penempatan yang juga boleh melampaui kuota (dipakai untuk menyiapkan keadaan). */
    public static function overfiller(): User
    {
        return OrgFixtures::user(['ASN.view', 'ASN.manage', 'MAN.review']);
    }

    /** @return array<string, mixed> */
    public static function data(array $slot, array $override = []): array
    {
        return $override + ['project_id' => $slot['project']->id, 'site_id' => $slot['site']->id, 'position_id' => $slot['position'], 'quantity' => 2,
            'target_date' => AssignmentFixtures::day(7), 'reason' => 'Kebutuhan operasional'];
    }

    public static function draft(array $slot, array $override = [], ?User $actor = null): ManpowerRequest
    {
        return app(SaveManpowerRequest::class)->handle($actor ?? self::manager(), null, self::data($slot, $override), 'mr-'.uniqid());
    }

    public static function submit(ManpowerRequest $request, User $creator): ApprovalRequest
    {
        return app(SubmitManpowerRequest::class)->handle($creator, $request->fresh(), 'ms-'.uniqid());
    }

    public static function approved(array $slot, array $override = []): ManpowerRequest
    {
        $creator = isset($override['overfill_reason']) ? self::reviewer() : self::manager();
        $request = self::draft($slot, $override, $creator);
        app(ApprovalEngine::class)->decide(self::submit($request, $creator), self::reviewer(), 'approve', null, 'ma-'.uniqid());

        return $request->fresh();
    }
}
