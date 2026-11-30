<?php

use App\Modules\Kpi\Actions\CancelKpiAssessment;
use App\Modules\Kpi\Actions\ChangeKpiTarget;
use App\Modules\Kpi\Actions\ReopenKpi;
use App\Modules\Kpi\KpiReader;
use App\Modules\Kpi\Models\KpiResult;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\KpiFixtures as K;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/* WF-KPI Calculate -> Review -> Final; tanpa self-approval; hasil final terkunci; koreksi = revisi baru; UAT-KPI periode lama tidak berubah. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
    $this->me = K::worker();
});

afterEach(fn () => Carbon::setTestNow());

function kpiEverything(): mixed
{
    return O::user(['KPI.view', 'KPI.assign', 'KPI.calculate', 'KPI.submit', 'KPI.review']);
}

function kpiFinals(array $worker, string $period = K::PERIOD): array
{
    return app(KpiReader::class)->final([$worker['employee']->id], $period)->all();
}

it('submits only a complete, current calculation of a finished period', function () {
    $assessment = K::assign($this->me, K::template());
    K::input($assessment, 0, 80);
    expect(fn () => K::submit($assessment))->toThrow(ValidationException::class); // belum dihitung
    K::calculate($assessment);
    expect(fn () => K::submit($assessment))->toThrow(ValidationException::class); // periode berjalan

    K::closePeriod();
    expect(fn () => K::submit($assessment))->toThrow(ValidationException::class); // perhitungan dari periode berjalan: data berubah
    K::calculate($assessment);
    K::input($assessment, 0, '');
    K::calculate($assessment);
    expect(fn () => K::submit($assessment))->toThrow(ValidationException::class); // belum lengkap
    K::input($assessment, 0, 80);
    K::calculate($assessment);

    expect(K::submit($assessment)->getAttribute('status'))->toBe('in_review')->and(KpiResult::sole()->status)->toBe('submitted');
});

it('becomes final only after another person approves, then it is locked', function () {
    $assessment = K::ready($this->me, 80);
    K::submit($assessment);
    expect(kpiFinals($this->me))->toBe([]);
    K::review($assessment);
    $result = KpiResult::sole();

    expect($assessment->fresh()->getAttribute('status'))->toBe('final')->and($result->status)->toBe('final')->and(kpiFinals($this->me))->toHaveCount(1)
        ->and(kpiFinals($this->me)[0]['total'])->toBe(80.0)->and(fn () => $result->update(['total' => 100]))->toThrow(RecordLockedException::class)
        ->and(fn () => K::input($assessment, 0, 100))->toThrow(ValidationException::class)
        ->and(fn () => app(CancelKpiAssessment::class)->handle(K::admin(), $assessment->fresh(), 'x', 'c1'))->toThrow(ValidationException::class)
        ->and(AuditLog::where('action', 'kpi.result.final')->sole()->critical)->toBeTrue();
});

it('refuses approval by the submitter, a contributor, or the assessed employee', function (string $who) {
    $actor = kpiEverything();
    $assessment = K::assign($this->me, K::template(), actor: $who === 'target' ? $actor : null);
    K::closePeriod();
    K::input($assessment, 0, 80, actor: $who === 'manual' ? $actor : null);

    if ($who === 'override') {
        K::input($assessment, 0, 95, 'override', $actor);
    }

    K::calculate($assessment);
    K::submit($assessment, $who === 'submitter' ? $actor : null);

    if ($who === 'assessed') {
        Rbac::grant($this->me['user'], Rbac::role('self-rev', ['KPI.view', 'KPI.review']));
        $actor = $this->me['user'];
    }

    expect(fn () => K::review($assessment, actor: $actor))->toThrow($who === 'submitter' ? SelfApprovalException::class : ValidationException::class)
        ->and($assessment->fresh()->getAttribute('status'))->toBe('in_review')->and(KpiResult::sole()->status)->toBe('submitted')
        ->and(DB::table('approval_requests')->where('transaction_type', 'kpi.result')->value('status'))->toBe('in_review');
})->with(['submitter', 'target', 'manual', 'override', 'assessed']);

it('refuses to finalise when the source data changed after submission', function () {
    $assessment = K::ready($this->me, 80);
    K::submit($assessment);
    DB::table('kpi_inputs')->insert(['assessment_id' => $assessment->id, 'indicator_id' => K::indicatorOf($assessment)->id, 'kind' => 'actual', 'value' => 99, 'note' => 'susulan', 'created_by' => K::admin()->id, 'created_at' => now()]);

    expect(fn () => K::review($assessment))->toThrow(ValidationException::class)->and($assessment->fresh()->getAttribute('status'))->toBe('in_review');
    K::review($assessment, 'return');
    expect($assessment->fresh()->getAttribute('status'))->toBe('returned');
});

it('returns with a reason; the next calculation is a new revision and the old one stays', function () {
    $assessment = K::ready($this->me, 80);
    K::submit($assessment);
    expect(fn () => K::review($assessment, 'return', note: ''))->toThrow(ValidationException::class);
    K::review($assessment, 'return');
    expect(fn () => K::submit($assessment))->toThrow(ValidationException::class); // hitung dulu

    K::input($assessment, 0, 90);
    K::calculate($assessment);
    K::submit($assessment);
    K::review($assessment);
    [$one, $two] = KpiResult::orderBy('revision')->get()->all();

    expect([$one->status, $one->total, $two->status, $two->total])->toBe(['returned', 80.0, 'final', 90.0])->and($one->decision_note)->toBe('Periksa lagi')
        ->and(kpiFinals($this->me)[0])->toMatchArray(['revision' => 2, 'total' => 90.0]);
});

it('keeps the old final result until a reopened revision is approved (UAT-KPI)', function () {
    $november = K::ready($this->me, 80);
    K::submit($november);
    K::review($november);
    $before = KpiResult::sole()->getAttributes();

    // Target efektif bulan berikutnya tidak menyentuh periode lama.
    $template = $november->template;
    $december = K::assign($this->me, $template, [200], '2026-12');
    app(ChangeKpiTarget::class)->handle(K::admin(), $december, K::indicatorOf($december), ['value' => '400', 'effective_from' => '2026-12-01', 'reason' => 'Naik'], 'u1');
    expect(fn () => app(ChangeKpiTarget::class)->handle(K::admin(), $november->fresh(), K::indicatorOf($november), ['value' => '400', 'effective_from' => '2026-11-30', 'reason' => 'x'], 'u2'))
        ->toThrow(ValidationException::class)->and(KpiResult::sole()->getAttributes())->toBe($before);

    expect(fn () => app(ReopenKpi::class)->handle(K::admin(), $november->fresh(), '', 'o1'))->toThrow(ValidationException::class);
    app(ReopenKpi::class)->handle(K::admin(), $november->fresh(), 'Data penjualan susulan', 'o2');
    K::input($november, 0, 95);
    K::calculate($november);

    expect(KpiResult::where('assessment_id', $november->id)->count())->toBe(2)->and(kpiFinals($this->me)[0])->toMatchArray(['revision' => 1, 'total' => 80.0]);
    K::submit($november);
    K::review($november);
    expect(kpiFinals($this->me)[0])->toMatchArray(['revision' => 2, 'total' => 95.0])->and(KpiResult::where('revision', 1)->where('assessment_id', $november->id)->sole()->total)->toBe(80.0);
});
