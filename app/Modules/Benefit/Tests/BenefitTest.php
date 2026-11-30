<?php

use App\Modules\Benefit\Actions\SaveBenefitProgram;
use App\Modules\Benefit\Actions\SaveEnrollment;
use App\Modules\Benefit\BenefitReconciliation;
use App\Modules\Benefit\Models\Enrollment;
use App\Modules\Payroll\Models\PayResult;
use Illuminate\Support\Carbon;
use Tests\Support\PayrollFixtures as P;

/* BEN: parameter berversi, kontribusi pemberi kerja tidak mengurangi gaji (UAT-BEN), histori efektif, rekonsiliasi. */

it('keeps employer contributions out of take-home pay and records history', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $me = P::employee();
    P::salary($me, 'GAJI | Gaji pokok | basic | 1000000 | ya');
    P::taxReady([$me]);
    $admin = P::actor(['BEN.view', 'BEN.manage', 'BEN.maintain', 'BEN.reconcile']);
    $program = app(SaveBenefitProgram::class)->handle($admin, ['code' => 'CTH', 'name' => 'Program contoh', 'basis' => 'basic', 'effective_from' => '2026-01-01', 'employee_percent' => '1', 'employer_percent' => '4'], 'p1');
    app(SaveEnrollment::class)->handle($admin, ['employee_number' => $me->employee_number, 'program_id' => $program->id, 'status' => 'active', 'effective_from' => '2026-11-01'], 'e1');
    P::closeMonth();
    $period = P::approve(P::period());
    $result = PayResult::sole();

    expect([(float) $result->net, (float) $result->deductions, (float) $result->employer])->toBe([990000.0, 10000.0, 40000.0])
        ->and(app(BenefitReconciliation::class)->exceptions($period, [$me->id])->pluck('issue')->all())->toBe(['no_number']);

    app(SaveEnrollment::class)->handle($admin, ['employee_number' => $me->employee_number, 'program_id' => $program->id, 'status' => 'inactive', 'member_number' => '123', 'effective_from' => '2026-12-01'], 'e2');
    expect(Enrollment::orderBy('id')->first()->effective_to->toDateString())->toBe('2026-11-30')->and((float) PayResult::sole()->net)->toBe(990000.0);

    $this->actingAs($admin)->get('/benefits')->assertOk()->assertSee('CTH');
    $this->get('/benefits/reconciliation')->assertOk();
    Carbon::setTestNow();
});
