<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Performance\Actions\CreateReviews;
use App\Modules\Performance\Actions\DecideReview;
use App\Modules\Performance\Actions\PublishReview;
use App\Modules\Performance\Actions\ReviseReview;
use App\Modules\Performance\Actions\SaveAssessment;
use App\Modules\Performance\Actions\SubmitReview;
use App\Modules\Performance\Database\Seeders\PerformanceSeeder;
use App\Modules\Performance\Models\PerformanceReview;
use Illuminate\Support\Facades\Storage;

/** Pembantu test PER. Buat karyawan SEBELUM KPI difinalkan (waktu maju ke 1 Desember). Angka contoh bukan nilai client (DEC-03). */
final class PerformanceFixtures
{
    public static function boot(): void
    {
        KpiFixtures::boot();
        (new PerformanceSeeder)->run();
        Storage::fake('performance');
    }

    /** @return array<string, mixed> karyawan berakun yang boleh melihat penilaian sendiri */
    public static function worker(?array $slot = null): array
    {
        $worker = KpiFixtures::worker($slot);
        Rbac::grant($worker['user'], Rbac::role('per-emp-'.$worker['user']->id, ['PER.view']), [['own']]);

        return $worker;
    }

    public static function admin(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PER.view', 'PER.assign', 'PER.submit'], $scopes);
    }

    public static function supervisor(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PER.view', 'PER.review'], $scopes);
    }

    public static function hr(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PER.view', 'PER.approve', 'PER.publish'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['PER.view'], $scopes);
    }

    public static function finalKpi(array $worker, int $actual = 80, ?KpiTemplate $template = null): KpiAssessment
    {
        $assessment = KpiFixtures::assign($worker, $template ?? KpiFixtures::template());
        KpiFixtures::closePeriod();
        self::finalise($assessment, $actual);

        return $assessment->fresh();
    }

    public static function finalise(KpiAssessment $assessment, int $actual): void
    {
        KpiFixtures::input($assessment, 0, $actual);
        KpiFixtures::calculate($assessment);
        KpiFixtures::submit($assessment);
        KpiFixtures::review($assessment);
    }

    /** KPI dibuka lagi lalu difinalkan dengan angka baru. */
    public static function reviseKpi(KpiAssessment $assessment, int $actual): void
    {
        app(ReopenKpi::class)->handle(KpiFixtures::admin(), $assessment->fresh(), 'Data susulan', 'ro-'.uniqid());
        self::finalise($assessment, $actual);
    }

    public static function create(array $assessments, ?User $actor = null): ?PerformanceReview
    {
        return app(CreateReviews::class)->handle($actor ?? self::admin(), ['assessment_ids' => array_map(fn (KpiAssessment $a) => $a->id, $assessments)], 'pc-'.uniqid());
    }

    public static function submit(PerformanceReview $review, ?User $actor = null): ?PerformanceReview
    {
        return app(SubmitReview::class)->handle($actor ?? self::admin(), $review->fresh(), 'ps-'.uniqid());
    }

    public static function assess(PerformanceReview $review, array $data = [], bool $send = true, ?User $actor = null): ?PerformanceReview
    {
        $data += ['manual_score' => '85', 'manual_reason' => 'Disiplin dan target tercapai', 'feedback' => 'Pertahankan pelayanan', 'improvement_plan' => 'Latihan produk', 'private_note' => null];

        return app(SaveAssessment::class)->handle($actor ?? self::supervisor(), $review->fresh(), $data, $send, 'pa-'.uniqid());
    }

    public static function decide(PerformanceReview $review, string $decision = 'approve', ?User $actor = null, ?string $note = null): ?PerformanceReview
    {
        return app(DecideReview::class)->handle($actor ?? self::hr(), $review->fresh(), $decision, $note ?? ($decision === 'approve' ? null : 'Lengkapi alasan'), 'pd-'.uniqid());
    }

    public static function publish(PerformanceReview $review, ?User $actor = null): ?PerformanceReview
    {
        return app(PublishReview::class)->handle($actor ?? self::hr(), $review->fresh(), 'pp-'.uniqid());
    }

    public static function revise(PerformanceReview $review, string $reason = 'Sengketa nilai', ?User $actor = null): mixed
    {
        return app(ReviseReview::class)->handle($actor ?? self::admin(), $review->fresh(), $reason, 'pr-'.uniqid());
    }

    /** Sampai menunggu persetujuan. */
    public static function reviewed(array $worker, int $actual = 80): PerformanceReview
    {
        $review = self::create([self::finalKpi($worker, $actual)]);
        self::submit($review);
        self::assess($review);

        return $review->fresh();
    }

    public static function published(array $worker, int $actual = 80): PerformanceReview
    {
        $review = self::reviewed($worker, $actual);
        self::decide($review);
        self::publish($review);

        return $review->fresh();
    }
}
