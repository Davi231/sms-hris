<?php

use App\Modules\Tax\Actions\ActivateTaxRule;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Modules\Tax\Actions\SaveTaxRule;
use App\Modules\Tax\Models\TaxResult;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayrollFixtures as P;

/* TAX: aturan diaktifkan orang lain; reviu oleh orang lain; parameter baru tidak mengubah hasil lama (UAT-TAX). */

it('needs a second person and keeps historical results', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $me = P::employee();
    P::salary($me, 'GAJI | Gaji pokok | basic | 1000000 | ya');
    $maker = P::tax();
    $rule = app(SaveTaxRule::class)->handle($maker, ['method' => 'flat_percent', 'percent' => '9', 'note' => 'Contoh', 'effective_from' => '2026-12-01'], 'r1');
    expect(fn () => app(ActivateTaxRule::class)->handle($maker, $rule, 'a0'))->toThrow(ValidationException::class);
    P::taxReady([$me], 2);
    P::closeMonth();
    $period = P::period();
    P::step($period, 'cutoff');
    $calculator = P::actor(['PAY.view', 'PAY.calculate', 'TAX.view', 'TAX.review'], ['employee.salary' => 'view']);
    P::step($period, 'calculate', $calculator);
    expect((float) TaxResult::sole()->amount)->toBe(20000.0)->and(fn () => app(ReviewTaxPeriod::class)->handle($calculator, $period->id, 'v0'))->toThrow(ValidationException::class);
    P::step($period, 'review');
    app(ReviewTaxPeriod::class)->handle(P::tax(), $period->id, 'v1');
    P::step($period, 'submit');
    P::decide($period);
    app(ActivateTaxRule::class)->handle(P::tax(), $rule, 'a1');

    expect((float) TaxResult::sole()->amount)->toBe(20000.0)->and(TaxResult::sole()->status)->toBe('reviewed');
    $this->actingAs(P::tax())->get('/tax')->assertOk();
    $this->get("/tax/export?period={$period->id}")->assertOk();
    Carbon::setTestNow();
});
