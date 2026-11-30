<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Employee\Actions\ActivateEmployee;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Employee\Models\Employee;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;

/** Pembantu test EMP: struktur ORG, pengguna dengan izin, dan employee yang sudah aktif. */
final class EmployeeFixtures
{
    private static int $nik = 3171000000000000;

    public static function boot(): void
    {
        OrgFixtures::boot();

        foreach (['emp.identity', 'emp.bank'] as $type) {
            ApprovalFixtures::workflow([[1, 'Persetujuan HR Manager', 'EMP.approve']], $type);
        }
    }

    public static function nik(): string
    {
        return (string) (self::$nik += 7);
    }

    public static function hr(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['EMP.view', 'EMP.create', 'EMP.update', 'EMP.submit', 'EMP.import'], $scopes);
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['EMP.view', 'EMP.approve'], $scopes);
    }

    /** @return array{0: int, 1: int} [unit_id, position_id] aktif */
    public static function org(string $code = 'OPS'): array
    {
        $unit = OrgFixtures::unit($code);
        $position = OrgFixtures::position('POS-'.$code, $unit->id);

        return [$unit->id, $position->id];
    }

    public static function draft(?User $actor = null, array $data = [], ?array $org = null): Employee
    {
        [$unit, $position] = $org ?? self::org('U'.random_int(100, 99999));
        $actor ??= self::hr();

        return app(CreateEmployee::class)->handle($actor, $data + ['full_name' => 'Siti Aminah', 'nik' => self::nik(), 'birth_date' => '1995-04-12', 'join_date' => BusinessDate::today()],
            ['unit_id' => $unit, 'position_id' => $position], 'c-'.uniqid());
    }

    public static function active(?User $actor = null, array $data = [], ?array $org = null): Employee
    {
        $actor ??= self::hr();
        $employee = self::draft($actor, $data, $org);
        app(ValidateEmployee::class)->handle($actor, $employee, 'v-'.uniqid());
        app(ActivateEmployee::class)->handle($actor, $employee->fresh(), 'a-'.uniqid());

        return $employee->fresh();
    }

    /** Mengajukan dan menyetujui perubahan sensitif oleh manager lain. */
    public static function change(User $submitter, Employee $employee, string $kind, array $payload, ?User $approver = null)
    {
        $request = app(SubmitSensitiveChange::class)->handle($submitter, $employee, $kind, $payload, 'uji', 'ch-'.uniqid());
        app(ApprovalEngine::class)->decide($request, $approver ?? self::manager(), 'approve', null, 'ap-'.uniqid());

        return $request;
    }
}
