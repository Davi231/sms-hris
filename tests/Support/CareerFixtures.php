<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Auth\Enums\AccountType;
use App\Modules\Career\Actions\SaveProfile;
use App\Modules\Career\Actions\SubmitApplication;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Actions\DecideVacancy;
use App\Modules\Recruitment\Actions\SaveVacancy;
use App\Modules\Recruitment\Actions\SubmitVacancy;
use App\Modules\Recruitment\Database\Seeders\RecruitmentSeeder;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Pembantu test ATS (lowongan) dan CAR. Waktu bawaan test 2026-11-02 07.30 WIB. */
final class CareerFixtures
{
    public static function boot(): void
    {
        ManpowerFixtures::boot();
        (new RecruitmentSeeder)->run();
        Storage::fake('career');
    }

    public static function staff(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ATS.view', 'ATS.create', 'ATS.update', 'ATS.submit', 'CAR.view'], $scopes);
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['ATS.view', 'ATS.approve', 'CAR.view'], $scopes);
    }

    /** @return array<string, mixed> */
    public static function data(array $override = []): array
    {
        return $override + ['title' => 'Petugas Kebersihan Gedung', 'location' => 'Jakarta Selatan', 'description' => 'Membersihkan area kerja.', 'requirements' => 'Teliti dan disiplin.',
            'quantity' => 1, 'opens_on' => '2026-11-02', 'closes_on' => '2026-11-30'];
    }

    public static function draft(array $override = [], ?User $actor = null): Vacancy
    {
        $request = ManpowerFixtures::approved(ManpowerFixtures::slot());

        return app(SaveVacancy::class)->handle($actor ?? self::staff(), null, self::data($override) + ['manpower_request_id' => $request->id], 'vs-'.uniqid());
    }

    public static function published(array $override = []): Vacancy
    {
        $staff = self::staff();
        $vacancy = self::draft($override, $staff);
        app(SubmitVacancy::class)->handle($staff, $vacancy, 'vu-'.uniqid());

        return app(DecideVacancy::class)->handle(self::manager(), $vacancy->fresh(), 'approve', null, 'vd-'.uniqid());
    }

    public static function applicant(bool $withProfile = true): User
    {
        $user = User::factory()->create(['account_type' => AccountType::Applicant]);
        Rbac::grant($user, Rbac::role('car-app-'.$user->id, ['PORTAL.career', 'CAR.view', 'CAR.apply', 'CAR.track']), [['own']]);

        if ($withProfile) {
            app(SaveProfile::class)->handle($user, ['name' => 'Pelamar '.$user->id, 'phone' => '081200000000', 'city' => 'Depok', 'last_education' => 'SMA', 'consent' => '1'], 'pf-'.uniqid());
        }

        return $user->fresh();
    }

    public static function cv(string $name = 'cv.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    public static function apply(User $user, Vacancy $vacancy, ?UploadedFile $cv = null): ?Application
    {
        return app(SubmitApplication::class)->handle($user, $vacancy, ['cv' => $cv ?? self::cv(), 'cover_note' => 'Siap bekerja'], 'ap-'.uniqid());
    }
}
