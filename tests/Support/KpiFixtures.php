<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Kpi\Actions\ActivateKpiVersion;
use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CalculateKpi;
use App\Modules\Kpi\Actions\CreateKpiTemplate;
use App\Modules\Kpi\Actions\ReviewKpi;
use App\Modules\Kpi\Actions\SaveKpiIndicator;
use App\Modules\Kpi\Actions\SaveKpiInput;
use App\Modules\Kpi\Actions\SubmitKpi;
use App\Modules\Kpi\Database\Seeders\KpiSeeder;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiResult;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Leave\Database\Seeders\LeaveSeeder;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Pembantu test KPI. Waktu bawaan 2026-11-02 (Senin) 07.30 WIB, periode contoh 2026-11; `closePeriod()` memajukan waktu ke 1 Desember.
 * Angka contoh bukan KPI client (DEC-03).
 */
final class KpiFixtures
{
    public const PERIOD = '2026-11';

    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new WorkSeeder)->run();
        (new LeaveSeeder)->run();
        (new KpiSeeder)->run();
        Storage::fake('work');
        Storage::fake('leave');
    }

    public static function closePeriod(): void
    {
        Carbon::setTestNow('2026-12-01 01:00:00');
    }

    public static function admin(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['KPI.view', 'KPI.configure', 'KPI.assign', 'KPI.calculate', 'KPI.submit'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['KPI.view', 'KPI.review'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['KPI.view'], $scopes);
    }

    /** @return array<string, mixed> karyawan berakun, ditempatkan, yang melihat KPI sendiri */
    public static function worker(?array $slot = null): array
    {
        $worker = AttendanceFixtures::worker($slot);
        Rbac::grant($worker['user'], Rbac::role('kpi-emp-'.$worker['user']->id, ['KPI.view', 'WRK.submit', 'WRK.view', 'LEV.submit', 'LEV.view']), [['own']]);

        return $worker;
    }

    /** @return array<string, mixed> */
    public static function indicator(array $data = []): array
    {
        return $data + ['name' => 'Penjualan', 'unit' => 'unit', 'weight' => '100', 'direction' => 'higher', 'source' => 'manual', 'form_field' => null];
    }

    public static function draftTemplate(array $indicators = [[]], ?User $actor = null): KpiTemplate
    {
        $actor ??= self::admin();
        $template = app(CreateKpiTemplate::class)->handle($actor, ['code' => 'KPI'.random_int(1000, 999999), 'name' => 'KPI Contoh'], 'kt-'.uniqid());

        foreach ($indicators as $i => $data) {
            self::addIndicator($template, $data + ['name' => 'Indikator '.($i + 1)], $actor);
        }

        return $template->fresh();
    }

    public static function addIndicator(KpiTemplate $template, array $data = [], ?User $actor = null): KpiIndicator
    {
        return app(SaveKpiIndicator::class)->handle($actor ?? self::admin(), $template->fresh()->draft(), null, self::indicator($data), 'ki-'.uniqid());
    }

    public static function template(array $indicators = [[]]): KpiTemplate
    {
        $template = self::draftTemplate($indicators);
        app(ActivateKpiVersion::class)->handle(self::admin(), $template->draft(), 'Aktifkan uji', 'ka-'.uniqid());

        return $template->fresh();
    }

    /** @param list<array<string, mixed>>|array<string, mixed> $worker  @param list<int|float|string> $targets menurut urutan indikator */
    public static function assign(array $worker, KpiTemplate $template, array $targets = [100], string $period = self::PERIOD, ?User $actor = null): ?KpiAssessment
    {
        $ids = $template->activeVersion()->indicators->pluck('id')->all();

        return app(AssignKpi::class)->handle($actor ?? self::admin(), ['template_id' => $template->id, 'period' => $period, 'effective_from' => null, 'employee_ids' => [$worker['employee']->id],
            'targets' => collect($ids)->mapWithKeys(fn (int $id, int $i) => [$id => (string) $targets[$i]])->all()], 'ks-'.uniqid());
    }

    public static function indicatorOf(KpiAssessment $assessment, int $position = 0): KpiIndicator
    {
        return KpiIndicator::query()->where('version_id', $assessment->template_version_id)->orderBy('position')->get()[$position];
    }

    public static function input(KpiAssessment $assessment, int $position, mixed $value, string $kind = 'actual', ?User $actor = null, string $note = 'Dari catatan penjualan'): void
    {
        app(SaveKpiInput::class)->handle($actor ?? self::admin(), $assessment->fresh(), self::indicatorOf($assessment, $position), ['kind' => $kind, 'value' => (string) $value, 'note' => $note], 'kn-'.uniqid());
    }

    public static function calculate(KpiAssessment $assessment, ?User $actor = null): KpiResult
    {
        return app(CalculateKpi::class)->handle($actor ?? self::admin(), $assessment->fresh(), 'kc-'.uniqid());
    }

    public static function submit(KpiAssessment $assessment, ?User $actor = null): ?KpiAssessment
    {
        return app(SubmitKpi::class)->handle($actor ?? self::admin(), $assessment->fresh(), 'ku-'.uniqid());
    }

    public static function review(KpiAssessment $assessment, string $decision = 'approve', ?User $actor = null, ?string $note = null): ?KpiAssessment
    {
        return app(ReviewKpi::class)->handle($actor ?? self::reviewer(), $assessment->fresh(), $decision, $note ?? ($decision === 'approve' ? null : 'Periksa lagi'), 'kv-'.uniqid());
    }

    /** Satu indikator manual, diisi, dihitung, dan (periode sudah ditutup) siap diajukan. */
    public static function ready(array $worker, int $actual = 80): KpiAssessment
    {
        $assessment = self::assign($worker, self::template());
        self::closePeriod();
        self::input($assessment, 0, $actual);
        self::calculate($assessment);

        return $assessment->fresh();
    }
}
