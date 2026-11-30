<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Organization\Actions\SavePositionChange;
use App\Modules\Organization\Actions\SaveSupervisorChange;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;

/** Pembantu test ORG: pengguna dengan izin, workflow persetujuan, dan jalan pintas membuat struktur yang sudah aktif. */
final class OrgFixtures
{
    public static function boot(): void
    {
        app(PermissionCatalog::class)->sync();

        foreach (['org.unit', 'org.position', 'org.supervisor'] as $type) {
            ApprovalFixtures::workflow([[1, 'Persetujuan HR Manager', 'ORG.approve']], $type);
        }
    }

    public static function hr(array $scopes = [['company']]): User
    {
        return self::user(['ORG.view', 'ORG.create', 'ORG.update', 'ORG.submit'], $scopes);
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return self::user(['ORG.view', 'ORG.approve'], $scopes);
    }

    public static function user(array $permissions, array $scopes = [['company']]): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('org-'.$user->id, array_merge(['PORTAL.management'], $permissions)), $scopes);

        return $user;
    }

    public static function today(int $plusDays = 0): string
    {
        return BusinessDate::now()->addDays($plusDays)->toDateString();
    }

    /** Menyimpan perubahan unit sebagai draf. */
    public static function unitDraft(User $actor, array $data, ?OrgUnit $unit = null): OrgUnitVersion
    {
        return app(SaveUnitChange::class)->handle($actor, $unit, $data + ['type' => 'department', 'effective_from' => self::today()], 'u-'.uniqid());
    }

    /** Unit yang sudah AKTIF (draf → diajukan → disetujui oleh manager lain). */
    public static function unit(string $code, ?int $parent = null, array $extra = []): OrgUnit
    {
        $hr = self::hr();
        $version = self::unitDraft($hr, $extra + ['code' => $code, 'name' => ucfirst(strtolower($code)), 'parent_unit_id' => $parent]);
        self::approve($hr, $version);

        return $version->unit;
    }

    public static function positionDraft(User $actor, array $data, ?OrgPosition $position = null): OrgPositionVersion
    {
        return app(SavePositionChange::class)->handle($actor, $position, $data + ['level' => 3, 'effective_from' => self::today()], 'p-'.uniqid());
    }

    public static function position(string $code, int $unitId, array $extra = []): OrgPosition
    {
        $hr = self::hr();
        $version = self::positionDraft($hr, $extra + ['code' => $code, 'name' => 'Jabatan '.$code, 'unit_id' => $unitId]);
        self::approve($hr, $version);

        return $version->position;
    }

    public static function supervisorDraft(User $actor, int $subject, ?int $supervisor, ?string $from = null): OrgSupervisorLink
    {
        return app(SaveSupervisorChange::class)->handle($actor, ['subject_user_id' => $subject, 'supervisor_user_id' => $supervisor, 'effective_from' => $from ?? self::today()], 's-'.uniqid());
    }

    /** Atasan yang sudah AKTIF. */
    public static function supervise(int $subject, ?int $supervisor, ?string $from = null): OrgSupervisorLink
    {
        $hr = self::hr();
        $link = self::supervisorDraft($hr, $subject, $supervisor, $from);
        self::approve($hr, $link);

        return $link->fresh();
    }

    /** Mengajukan lalu menyetujui lewat engine oleh manager yang berbeda. */
    public static function approve(User $submitter, $change, ?User $manager = null): void
    {
        $request = app(SubmitOrgChange::class)->handle($submitter, $change, 'sb-'.uniqid());
        app(ApprovalEngine::class)->decide($request, $manager ?? self::manager(), 'approve', null, 'ap-'.uniqid());
    }
}
