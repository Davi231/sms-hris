<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Work\Actions\AddWorkPhotos;
use App\Modules\Work\Actions\ReviewWorkReport;
use App\Modules\Work\Actions\SaveWorkReport;
use App\Modules\Work\Actions\SubmitWorkReport;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use App\Modules\Work\Models\WorkReport;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Pembantu test WRK. Template contoh: catatan (wajib), penjualan (angka wajib), foto (wajib 2-3). Waktu bawaan 2026-11-02 07.30 WIB. */
final class WorkFixtures
{
    public static function boot(): void
    {
        FormFixtures::boot();
        (new WorkSeeder)->run();
        Storage::fake('work');
    }

    /** @return array<string, mixed> karyawan berakun, ditempatkan, dengan satu template yang ditugaskan ke proyeknya */
    public static function worker(array $siteData = [], ?FormTemplate $template = null): array
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('wrk-emp-'.$user->id, ['PORTAL.employee', 'WRK.submit', 'WRK.view']), [['own']]);
        $employee = AssignmentFixtures::employee();
        $employee->update(['user_id' => $user->id]);
        $slot = AssignmentFixtures::slot([], $siteData);
        $placement = AssignmentFixtures::place($employee, $slot);
        $template ??= self::template();
        FormFixtures::assign($template, 'project', $slot['project']->id);

        return ['user' => $user, 'employee' => $employee, 'placement' => $placement, 'slot' => $slot, 'template' => $template];
    }

    public static function template(array $data = []): FormTemplate
    {
        return FormFixtures::published([
            ['type' => 'text', 'label' => 'Catatan', 'required' => true],
            ['type' => 'number', 'label' => 'Penjualan', 'required' => true, 'min' => '0'],
            ['type' => 'photo', 'label' => 'Foto', 'required' => true, 'min_photos' => 2, 'max_photos' => 3],
        ], $data + ['name' => 'Laporan SPG']);
    }

    public static function supervisor(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['WRK.view', 'WRK.review'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['WRK.view'], $scopes);
    }

    /** Foto sah yang isinya berbeda untuk tiap lebar. */
    public static function photo(int $width = 40): UploadedFile
    {
        return UploadedFile::fake()->image("foto-{$width}.jpg", $width, 30);
    }

    /** @return array{report: WorkReport, errors: array<string, string>} */
    public static function save(array $worker, array $answers = ['catatan' => 'Ramai', 'penjualan' => '12'], ?string $date = null, ?WorkReport $report = null): array
    {
        $data = ['template_id' => $worker['template']->id, 'work_date' => $date ?? ShiftFixtures::day(), 'answers' => $answers];

        return app(SaveWorkReport::class)->handle($worker['user'], $report?->fresh(), $data, 'ws-'.uniqid());
    }

    public static function photos(array $worker, WorkReport $report, array $files): array
    {
        return app(AddWorkPhotos::class)->handle($worker['user'], $report->fresh(), ['foto' => $files], 'wp-'.uniqid());
    }

    public static function submit(array $worker, WorkReport $report): ?WorkReport
    {
        return app(SubmitWorkReport::class)->handle($worker['user'], $report->fresh(), 'wx-'.uniqid());
    }

    public static function submitted(array $worker, ?string $date = null): WorkReport
    {
        $report = self::save($worker, date: $date)['report'];
        self::photos($worker, $report, [self::photo(40), self::photo(41)]);

        return self::submit($worker, $report);
    }

    public static function review(WorkReport $report, string $decision = 'approve', ?string $note = null, ?User $actor = null): ?WorkReport
    {
        $fresh = $report->fresh();

        return app(ReviewWorkReport::class)->handle($actor ?? self::supervisor(), $fresh, $decision, $note ?? ($decision === 'approve' ? null : 'Perbaiki angkanya'), 'wv-'.uniqid(), RecordVersion::of($fresh, $fresh->current()));
    }
}
