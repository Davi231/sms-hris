<?php

use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\KpiMath;
use App\Modules\Kpi\Models\KpiResult;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures;
use Tests\Support\KpiFixtures as K;

/* KPI-004 kalkulasi dapat direproduksi dengan versi formula yang sama; EX-KPI: target nol atau sumber belum final = belum lengkap; override beralasan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
    $this->me = K::worker();
});

afterEach(fn () => Carbon::setTestNow());

it('reproduces the PRD H.1 example: 89.6, and again from the stored snapshot', function () {
    $template = K::template(array_map(fn ($w) => ['weight' => $w], ['40', '20', '15', '15', '10']));
    $assessment = K::assign($this->me, $template, [100, 100, 100, 100, 100]);
    K::closePeriod();

    foreach ([84, 95, 90, 100, 85] as $i => $actual) {
        K::input($assessment, $i, $actual);
    }

    $result = K::calculate($assessment);
    $again = array_map(fn (array $l) => ['weight' => $l['weight'], 'score' => KpiMath::score($l['direction'], (float) $l['actual'], (float) $l['target'], (float) $result->parameters['score_cap'])['score']], $result->lines);

    expect($result->total)->toBe(89.6)->and($result->formula)->toBe('kpi-1')->and(KpiMath::total($again))->toBe(89.6)
        ->and(KpiCalculator::fingerprint(...array_values(collect(app(KpiCalculator::class)->build($assessment->fresh()))->only(['lines', 'total'])->all())))->toBe(KpiCalculator::fingerprint($result->lines, $result->total));
});

it('never invents a score for target zero, missing actual, or lower-is-better', function () {
    expect(KpiMath::score('higher', 5.0, 0.0))->toBe(['score' => null, 'reason' => 'target_zero'])
        ->and(KpiMath::score('higher', null, 10.0))->toBe(['score' => null, 'reason' => 'no_data'])
        ->and(KpiMath::score('lower', 5.0, 10.0))->toBe(['score' => null, 'reason' => 'no_formula'])
        ->and(KpiMath::score('higher', 0.0, 10.0))->toBe(['score' => 0.0, 'reason' => null])
        ->and(KpiMath::score('higher', 30.0, 10.0))->toBe(['score' => 300.0, 'reason' => null])
        ->and(KpiMath::score('higher', 30.0, 10.0, 120))->toBe(['score' => 120.0, 'reason' => null])
        ->and(KpiMath::total([['weight' => 50, 'score' => 100], ['weight' => 50, 'score' => null]]))->toBeNull();
});

it('fills an incomplete indicator only by an override with a reason, and audits it', function () {
    $template = K::template([['weight' => '60'], ['weight' => '40', 'direction' => 'lower', 'name' => 'Komplain']]);
    $assessment = K::assign($this->me, $template, [100, 2]);
    K::closePeriod();
    K::input($assessment, 0, 90);
    K::input($assessment, 1, 1);
    $result = K::calculate($assessment);
    expect($result->total)->toBeNull()->and($result->lines[1]['reason'])->toBe('no_formula');

    expect(fn () => K::input($assessment, 1, 100, 'override', note: ''))->toThrow(ValidationException::class);
    K::input($assessment, 1, 80, 'override', note: 'Disepakati dalam rapat');
    $result = K::calculate($assessment);

    expect($result->total)->toBe(86.0)->and($result->lines[1]['override']['note'])->toBe('Disepakati dalam rapat')->and($result->lines[1]['computed'])->toBeNull()
        ->and(AuditLog::where('action', 'kpi.input.saved')->latest('id')->first()->critical)->toBeTrue();

    K::input($assessment, 1, '', 'override', note: 'Dicabut');
    expect(K::calculate($assessment)->total)->toBeNull();
});

it('accepts a manual value only for manual indicators', function () {
    $assessment = K::assign($this->me, K::template([['source' => 'attendance_rate']]));

    expect(fn () => K::input($assessment, 0, 90))->toThrow(ValidationException::class);
});

it('is incomplete while the period runs, even with an override, and respects the score cap', function () {
    $assessment = K::assign($this->me, K::template());
    K::input($assessment, 0, 500);
    K::input($assessment, 0, 90, 'override');
    expect(K::calculate($assessment)->lines[0])->toMatchArray(['reason' => 'period_open', 'score' => null]);

    K::input($assessment, 0, '', 'override', note: 'Cabut');
    AttendanceFixtures::parameter('kpi.score_cap', 120);
    K::closePeriod();
    $result = K::calculate($assessment);

    expect($result->total)->toBe(120.0)->and($result->parameters['score_cap'])->toEqual(120)
        ->and(fn () => K::input($assessment, 0, 121, 'override'))->toThrow(ValidationException::class);
});

it('updates the draft result instead of piling up revisions', function () {
    $assessment = K::ready($this->me, 80);
    K::input($assessment, 0, 90);
    expect($assessment->fresh()->getAttribute('status'))->toBe('assigned'); // hasil lama usang
    K::calculate($assessment);

    expect(KpiResult::count())->toBe(1)->and($assessment->fresh()->revision)->toBe(1)->and(KpiResult::sole()->total)->toBe(90.0);
});
