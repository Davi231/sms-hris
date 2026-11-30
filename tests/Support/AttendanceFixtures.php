<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\SaveAttendancePolicy;
use App\Modules\Attendance\Database\Seeders\AttendanceSeeder;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Pembantu test ATT: karyawan berakun yang ditempatkan pada site berradius 100 m (koordinat contoh), jadwal terbit, dan clock.
 * Waktu test bawaan 2026-11-02 00:30 UTC = 07.30 WIB; shift contoh 08.00-16.00.
 */
final class AttendanceFixtures
{
    public const NOW = '2026-11-02 00:30:00';

    public const INSIDE = ['latitude' => '-6.2000000', 'longitude' => '106.8166667', 'accuracy' => 10];

    /** Sekitar 1,1 km di utara titik site. */
    public const OUTSIDE = ['latitude' => '-6.1900000', 'longitude' => '106.8166667', 'accuracy' => 10];

    public static function boot(): void
    {
        ShiftFixtures::boot();
        (new AttendanceSeeder)->run();
        Storage::fake('attendance');
    }

    /** @return array{user: User, employee: Employee, placement: Assignment, slot: array<string, mixed>} */
    public static function worker(?array $slot = null, array $placement = []): array
    {
        $user = self::portalUser();
        $employee = AssignmentFixtures::employee();
        $employee->update(['user_id' => $user->id]);
        $slot ??= AssignmentFixtures::slot();

        return ['user' => $user, 'employee' => $employee, 'placement' => AssignmentFixtures::place($employee, $slot, $placement), 'slot' => $slot];
    }

    public static function portalUser(): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('att-emp-'.$user->id, ['PORTAL.employee', 'ATT.submit', 'ATT.view', 'SHF.view']), [['own']]);

        return $user;
    }

    public static function admin(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ATT.view', 'ATT.configure', 'ATT.correct', 'ATT.import', 'ATT.export'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ATT.view', 'ATT.review'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ATT.view'], $scopes);
    }

    /** Menerbitkan shift pada hari ke-$day; bawaan 08.00-16.00. */
    public static function shift(array $worker, int $day = 0, ?ShiftTemplate $template = null): ShiftEntry
    {
        return ShiftFixtures::published($worker['placement'], $day, $template);
    }

    public static function clock(array $worker, string $type = 'in', array $data = [], ?string $key = null): ?AttendanceRecord
    {
        return app(ClockAttendance::class)->handle($worker['user'], $data + ['type' => $type] + self::INSIDE, $key ?? 'ck-'.uniqid());
    }

    public static function selfie(string $name = 'selfie.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 640, 480);
    }

    public static function requireSelfie(int $siteId, bool $required = true): void
    {
        app(SaveAttendancePolicy::class)->handle(self::admin(), $siteId, $required, ShiftFixtures::day(), 'Kebijakan uji', 'pl-'.uniqid());
    }

    public static function parameter(string $key, mixed $value): void
    {
        SystemParameter::create(['key' => $key, 'version' => 1 + (int) SystemParameter::where('key', $key)->max('version'), 'value' => $value, 'status' => 'approved', 'effective_from' => '2026-01-01']);
    }
}
