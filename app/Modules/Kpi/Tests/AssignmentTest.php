<?php

use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CancelKpiAssessment;
use App\Modules\Kpi\Actions\ChangeKpiTarget;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiTarget;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\KpiFixtures as K;
use Tests\Support\Rbac;

/* KPI-002 target individu: periode, nilai, tanggal efektif; satu penilaian per karyawan per bulan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
    $this->me = K::worker();
    $this->template = K::template();
});

afterEach(fn () => Carbon::setTestNow());

function kpiChangeTarget(KpiAssessment $a, string $value, string $from, string $reason = 'Revisi sasaran'): ?KpiTarget
{
    return app(ChangeKpiTarget::class)->handle(K::admin(), $a->fresh(), K::indicatorOf($a), ['value' => $value, 'effective_from' => $from, 'reason' => $reason], 'tg-'.uniqid());
}

it('assigns a month to several employees at once, pinned to the active version and placement', function () {
    $other = K::worker();
    $ids = [$this->me['employee']->id, $other['employee']->id];
    $indicator = $this->template->activeVersion()->indicators->first();
    app(AssignKpi::class)->handle(K::admin(), ['template_id' => $this->template->id, 'period' => K::PERIOD, 'employee_ids' => $ids, 'targets' => [$indicator->id => '120,5']], 'as1');
    $rows = KpiAssessment::orderBy('employee_id')->get();

    expect($rows)->toHaveCount(2)->and($rows[0]->site_id)->toBe($this->me['slot']['site']->id)->and($rows[0]->period_end->toDateString())->toBe('2026-11-30')
        ->and($rows[0]->effectiveTargets()[$indicator->id]->value)->toBe(120.5)->and($rows[0]->effectiveTargets()[$indicator->id]->effective_from->toDateString())->toBe('2026-11-01')
        ->and(AuditLog::where('action', 'kpi.assessment.assigned')->count())->toBe(2);
});

it('saves nothing when any selected employee already has that month', function () {
    K::assign($this->me, $this->template);
    $other = K::worker();
    $indicator = $this->template->activeVersion()->indicators->first();

    expect(fn () => app(AssignKpi::class)->handle(K::admin(), ['template_id' => $this->template->id, 'period' => K::PERIOD, 'employee_ids' => [$other['employee']->id, $this->me['employee']->id], 'targets' => [$indicator->id => '10']], 'as2'))
        ->toThrow(ValidationException::class)->and(KpiAssessment::count())->toBe(1);
    expect(K::assign($this->me, $this->template, period: '2026-12'))->not->toBeNull();
});

it('requires every target and a date inside the period', function (array $change, string $field) {
    $indicator = $this->template->activeVersion()->indicators->first();
    $data = $change + ['template_id' => $this->template->id, 'period' => K::PERIOD, 'employee_ids' => [$this->me['employee']->id], 'targets' => [$indicator->id => '10']];

    try {
        app(AssignKpi::class)->handle(K::admin(), $data, 'as3');
        $this->fail('harus ditolak');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors())[0])->toStartWith($field);
    }

    expect(KpiAssessment::count())->toBe(0);
})->with(['tanpa target' => [['targets' => []], 'targets'], 'target negatif' => [['targets' => [0 => 'x']], 'targets'], 'bulan salah' => [['period' => '2026-13'], 'period'],
    'efektif lewat periode' => [['effective_from' => '2026-12-01'], 'effective_from'], 'tanpa karyawan' => [['employee_ids' => []], 'employee_ids']]);

it('keeps every target version and applies the latest effective one', function () {
    $a = K::assign($this->me, $this->template);
    kpiChangeTarget($a, '150', '2026-11-10');

    expect(fn () => kpiChangeTarget($a, '90', '2026-11-05'))->toThrow(ValidationException::class) // sebelum target terakhir
        ->and(fn () => kpiChangeTarget($a, '90', '2026-12-01'))->toThrow(ValidationException::class)
        ->and(fn () => kpiChangeTarget($a, '90', '2026-11-10', ''))->toThrow(ValidationException::class);
    kpiChangeTarget($a, '160', '2026-11-10');

    expect(KpiTarget::count())->toBe(3)->and($a->fresh()->effectiveTargets()[K::indicatorOf($a)->id]->value)->toBe(160.0)
        ->and(AuditLog::where('action', 'kpi.target.changed')->count())->toBe(2);
});

it('cancels a wrong assignment and allows the month again', function () {
    $a = K::assign($this->me, $this->template);
    app(CancelKpiAssessment::class)->handle(K::admin(), $a, 'Salah template', 'cx');

    expect($a->fresh()->getAttribute('status'))->toBe('cancelled')->and(fn () => kpiChangeTarget($a, '1', '2026-11-01'))->toThrow(ValidationException::class)
        ->and(K::assign($this->me, $this->template)->id)->not->toBe($a->id);
});

it('stays inside the actor scope and never lets anyone manage their own KPI', function () {
    $other = K::worker();
    $scoped = K::admin([['site', $other['slot']['site']->id]]);

    expect(fn () => K::assign($this->me, $this->template, actor: $scoped))->toThrow(AuthorizationException::class);
    Rbac::grant($this->me['user'], Rbac::role('self-kpi', ['KPI.view', 'KPI.assign', 'KPI.calculate', 'KPI.submit']));
    expect(fn () => K::assign($this->me, $this->template, actor: $this->me['user']))->toThrow(ValidationException::class);
    $a = K::assign($this->me, $this->template);
    expect(fn () => K::input($a, 0, 999, actor: $this->me['user']))->toThrow(ValidationException::class)
        ->and(fn () => K::calculate($a, $this->me['user']))->toThrow(ValidationException::class);
});
