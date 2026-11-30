<?php

use App\Modules\Benefit\Models\BenefitProgram;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Tax\Models\TaxRule;
use Illuminate\Support\Carbon;
use Tests\Support\Forms as F;
use Tests\Support\PayrollFixtures as P;

/* Setiap formulir Fase 5 ditekan dari halaman yang tampil. Angka hanya contoh (DEC-04). */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->employee = P::employee();
    Carbon::setTestNow('2026-12-01 01:00:00');
});

afterEach(fn () => Carbon::setTestNow());

it('submits every payroll, tax, and benefit form through a whole period', function () {
    $number = $this->employee->employee_number;
    $staff = P::staff()->fresh();
    $manager = P::manager()->fresh();
    $finance = P::finance()->fresh();
    $tax = P::tax()->fresh();
    $reviewer = P::tax()->fresh();
    $benefit = P::actor(['BEN.view', 'BEN.manage', 'BEN.maintain', 'BEN.reconcile'])->fresh();

    $this->actingAs($benefit);
    F::ok($this, '/benefits', '/benefits/programs', ['code' => 'JKK', 'name' => 'Contoh program', 'basis' => 'basic', 'effective_from' => '2026-01-01', 'employee_percent' => '1', 'employer_percent' => '2']);
    $program = BenefitProgram::query()->sole();
    F::ok($this, '/benefits', '/benefits/enrollments', ['employee_number' => $number, 'program_id' => (string) $program->id, 'member_number' => 'M-1', 'status' => 'active', 'effective_from' => '2026-01-01']);

    $this->actingAs($staff);
    F::ok($this, "/payroll/salaries?number={$number}", '/payroll/salaries', ['employee_number' => $number, 'effective_from' => '2026-01-01', 'components' => 'GAJI | Gaji pokok | basic | 4000000 | ya', 'reason' => 'Awal']);

    $this->actingAs($tax);
    F::ok($this, '/tax', '/tax/rules', ['method' => 'manual', 'effective_from' => '2026-01-01', 'note' => 'Contoh uji']);
    $rule = TaxRule::query()->sole();
    F::ok($this, '/tax', '/tax/profiles', ['employee_number' => $number, 'tax_status' => 'CONTOH', 'tax_number' => '123456789012345', 'effective_from' => '2026-01-01']);
    $this->actingAs($reviewer);
    F::ok($this, '/tax', "/tax/rules/{$rule->id}/activate");

    $this->actingAs($staff);
    F::ok($this, '/payroll', '/payroll', ['month' => '2026-11']);
    $period = PayrollPeriod::query()->sole();
    $page = "/payroll/{$period->id}";
    $step = fn (string $name, array $fill = []) => F::ok($this, $page, "{$page}/{$name}", $fill);
    F::ok($this, $page, "{$page}/adjustments", ['employee_number' => $number, 'code' => 'BONUS', 'name' => 'Bonus', 'kind' => 'earning', 'amount' => '100000', 'reason' => 'Contoh']);
    $adjustment = PayAdjustment::query()->sole();
    F::ok($this, $page, "{$page}/adjustments", [], ['remove' => $adjustment->id]);
    expect($adjustment->fresh()->removed_at)->not->toBeNull();
    $step('cutoff');
    $step('calculate');

    // Pajak manual: angka diisi Tax, lalu direviu orang lain.
    $result = TaxResult::query()->sole();
    $this->actingAs($tax);
    F::ok($this, "/tax?period={$period->id}", "/tax/results/{$result->id}", ['amount' => '50000', 'reason' => 'Angka contoh']);
    $this->actingAs($staff);
    $step('calculate');
    $this->actingAs($reviewer);
    F::ok($this, "/tax?period={$period->id}", '/tax/review');

    $this->actingAs($manager);
    $step('review');
    $this->actingAs($staff);
    $step('submit');
    $this->actingAs($manager);
    F::ok($this, $page, "{$page}/decide", ['decision' => 'approve']);
    $step('publish');
    $this->get("{$page}/slips/".PayResult::query()->where('period_id', $period->id)->sole()->id)->assertOk();
    $this->actingAs($finance);
    $step('prepare');
    $this->get("{$page}/bank")->assertOk()->streamedContent();
    $step('void_export', ['reason' => 'File tidak dipakai']);
    F::ok($this, $page, "{$page}/payments", ['payments' => [(string) Payment::query()->sole()->id], 'bank_reference' => 'TRF-1']);
    $step('reconcile');
    $step('close');

    // Periode koreksi, lalu buka kembali sebelum diterbitkan.
    $this->actingAs($staff);
    F::ok($this, '/payroll', '/payroll', ['source_id' => (string) $period->id]);
    $fix = PayrollPeriod::query()->whereNotNull('source_id')->sole();
    F::ok($this, "/payroll/{$fix->id}", "/payroll/{$fix->id}/adjustments", ['employee_number' => $number, 'code' => 'KOREKSI', 'name' => 'Koreksi', 'kind' => 'earning', 'amount' => '1000', 'reason' => 'Contoh']);
    F::ok($this, "/payroll/{$fix->id}", "/payroll/{$fix->id}/cutoff");
    F::ok($this, "/payroll/{$fix->id}", "/payroll/{$fix->id}/reopen", ['reason' => 'Perlu diulang']);

    expect($period->fresh()->getAttribute('status'))->toBe('closed')->and($fix->fresh()->getAttribute('status'))->toBe('open');
});
