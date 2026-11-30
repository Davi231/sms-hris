<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Actions\PublishShifts;
use App\Modules\Shift\Actions\SaveShiftEntry;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Database\Seeders\ShiftSeeder;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPublication;
use App\Modules\Shift\Models\ShiftTemplate;

/** Pembantu test SHF: pelaku, template, penempatan berjalan, draf, dan publikasi. Jam hanya contoh (bukan aturan client). */
final class ShiftFixtures
{
    public static function boot(): void
    {
        AssignmentFixtures::boot();
        (new ShiftSeeder)->run();
    }

    /** Seperti role Attendance Admin: konfigurasi, koreksi, impor, publikasi. */
    public static function admin(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SHF.view', 'SHF.configure', 'SHF.correct', 'SHF.import', 'SHF.publish'], $scopes);
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SHF.view', 'SHF.manage'], $scopes);
    }

    public static function editor(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SHF.view', 'SHF.edit'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SHF.view', 'SHF.review'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SHF.view'], $scopes);
    }

    /** Karyawan biasa: hanya portal Employee, jadwal milik sendiri. */
    public static function portalUser(): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('shf-emp-'.$user->id, ['PORTAL.employee', 'SHF.view', 'SHF.download']), [['own']]);

        return $user;
    }

    public static function day(int $plus = 0): string
    {
        return AssignmentFixtures::day($plus);
    }

    /** @return array<string, mixed> */
    public static function templateData(array $override = []): array
    {
        return $override + ['code' => 'SH'.random_int(1000, 999999), 'name' => 'Shift Pagi', 'site_id' => null, 'start_time' => '08:00', 'end_time' => '16:00',
            'break_start' => '12:00', 'break_minutes' => 60, 'effective_from' => self::day(-30), 'reason' => null];
    }

    public static function template(array $override = [], ?User $actor = null): ShiftTemplate
    {
        return app(SaveShiftTemplate::class)->handle($actor ?? self::admin(), null, self::templateData($override), 'tp-'.uniqid());
    }

    public static function night(array $override = []): ShiftTemplate
    {
        return self::template($override + ['name' => 'Shift Malam', 'start_time' => '22:00', 'end_time' => '06:00', 'break_start' => '02:00']);
    }

    public static function placed(?array $slot = null, ?Employee $employee = null, array $override = []): Assignment
    {
        return AssignmentFixtures::place($employee, $slot, $override);
    }

    public static function draft(Assignment $placement, int $day, ?ShiftTemplate $template = null, array $override = [], ?User $actor = null): ?ShiftEntry
    {
        $kind = $override['kind'] ?? 'shift';

        return app(SaveShiftEntry::class)->handle($actor ?? self::admin(), $override + ['employee_id' => $placement->employee_id, 'assignment_id' => $placement->id,
            'work_date' => self::day($day), 'kind' => $kind, 'template_id' => $kind === 'shift' ? ($template ?? self::template())->id : null, 'note' => null], 'se-'.uniqid());
    }

    public static function publish(int $from = 0, int $to = 30, ?User $actor = null, array $filter = []): ?ShiftPublication
    {
        return app(PublishShifts::class)->handle($actor ?? self::admin(), $filter + ['from' => self::day($from), 'to' => self::day($to)], 'pb-'.uniqid());
    }

    /** Draf yang langsung diterbitkan. */
    public static function published(Assignment $placement, int $day, ?ShiftTemplate $template = null, array $override = []): ShiftEntry
    {
        $row = self::draft($placement, $day, $template, $override);
        self::publish($day, $day, null, ['employee_id' => $placement->employee_id]);

        return $row->fresh();
    }
}
