<?php

use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Performance\Models\PerformanceReview;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\KpiFixtures;
use Tests\Support\PerformanceFixtures as P;

/* PER-004 revisi tercatat; EX-PER sengketa membuka versi baru, bukan overwrite; KPI yang direvisi menahan persetujuan dan publikasi. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::worker();
});

afterEach(fn () => Carbon::setTestNow());

function perSees($test, array $me, PerformanceReview $review): string
{
    return $test->actingAs($me['user'])->get("/employee/performance/{$review->id}")->assertOk()->getContent();
}

it('opens a dispute as a new revision while the published one stays visible', function () {
    $review = P::published($this->me);
    expect(fn () => P::revise($review, ''))->toThrow(ValidationException::class);
    P::revise($review, 'Karyawan mengajukan sengketa');
    $fresh = $review->fresh();

    expect([$fresh->getAttribute('status'), $fresh->revision, $fresh->published_revision])->toBe(['draft', 2, 1])
        ->and($fresh->current()->revision_reason)->toBe('Karyawan mengajukan sengketa')->and(perSees($this, $this->me, $review))->toContain('Pertahankan pelayanan');

    P::submit($fresh);
    P::assess($fresh, ['manual_score' => '92', 'feedback' => 'Nilai diperbaiki']);
    P::decide($fresh);
    expect(perSees($this, $this->me, $review))->toContain('Pertahankan pelayanan')->not->toContain('Nilai diperbaiki');
    P::publish($fresh);
    [$one, $two] = $fresh->versions()->get()->all();

    expect(perSees($this, $this->me, $review))->toContain('Nilai diperbaiki')->not->toContain('Pertahankan pelayanan')
        ->and([$one->status, $one->manual_score, $two->status, $two->manual_score])->toBe(['published', 85.0, 'published', 92.0]);
});

it('holds approval and publication once the KPI is revised, until a new revision takes the new result', function () {
    $review = P::reviewed($this->me, 80);
    $assessment = KpiFixtures::class;
    $kpi = KpiAssessment::findOrFail($review->kpi_assessment_id);
    app(ReopenKpi::class)->handle(KpiFixtures::admin(), $kpi, 'Data susulan', 'x1');

    expect(fn () => P::decide($review))->toThrow(ValidationException::class); // KPI sedang dibuka
    P::finalise($kpi, 95);
    expect(fn () => P::decide($review))->toThrow(ValidationException::class)->and(fn () => P::revise($review))->toThrow(ValidationException::class); // menunggu persetujuan: kembalikan dulu

    P::decide($review, 'return');
    $fresh = $review->fresh();
    expect($fresh->current()->kpi_total)->toBe(95.0)->and($fresh->current()->kpi_revision)->toBe(2)->and($fresh->versions()->first()->kpi_total)->toBe(80.0);
    P::assess($fresh);
    P::decide($fresh);
    P::reviseKpi($kpi, 60);

    expect(fn () => P::publish($fresh))->toThrow(ValidationException::class);
    P::revise($fresh, 'KPI direvisi');
    expect($fresh->fresh()->current()->kpi_total)->toBe(60.0)->and($fresh->fresh()->getAttribute('status'))->toBe('draft');
});

it('keeps the published KPI numbers when the KPI is revised afterwards', function () {
    $review = P::published($this->me, 80);
    P::reviseKpi(KpiAssessment::findOrFail($review->kpi_assessment_id), 40);

    expect($review->fresh()->publishedVersion()->kpi_total)->toBe(80.0)->and(perSees($this, $this->me, $review))->toContain('80,00')->not->toContain('40,00');
});

it('refuses a revision when there is nothing to revise', function () {
    $review = P::create([P::finalKpi($this->me)]);

    expect(fn () => P::revise($review))->toThrow(ValidationException::class);
    P::reviseKpi(KpiAssessment::findOrFail($review->kpi_assessment_id), 55);
    expect(fn () => P::submit($review))->toThrow(ValidationException::class);
    P::revise($review, 'KPI direvisi');
    P::submit($review);
    expect($review->fresh()->current()->kpi_total)->toBe(55.0)->and($review->fresh()->revision)->toBe(2);
});
