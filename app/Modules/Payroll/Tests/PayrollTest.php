<?php

use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Models\PayResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\PayrollFixtures as P;

/* PAY: input belum lengkap memblokir karyawan terkait; nominal terenkripsi; slip sendiri sesudah publikasi (UX-05). */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::employee();
    P::salary($this->me, 'GAJI | Gaji pokok | basic | 4000000 | ya');
});

afterEach(fn () => Carbon::setTestNow());

it('blocks an employee whose tax is not available, and pays nobody blocked', function () {
    P::closeMonth();
    $period = P::period();
    P::step($period, 'cutoff');
    P::step($period, 'calculate');
    $result = PayResult::sole();
    P::step($period, 'review');

    expect($result->status)->toBe('blocked')->and(collect($result->issues)->pluck('key')->all())->toContain('tax_profile')
        ->and(fn () => P::step($period, 'submit'))->toThrow(ValidationException::class);
});

it('needs the salary field to edit salaries and stores amounts encrypted', function () {
    $noField = P::actor(['PAY.view', 'PAY.adjust']);

    expect(fn () => app(SaveSalaryStructure::class)->handle($noField, ['employee_number' => $this->me->employee_number], 'x'))->toThrow(HttpException::class)
        ->and(DB::table('pay_salaries')->value('components'))->not->toContain('4000000');
});

it('shows the payslip to its owner only after publication, as page and PDF', function () {
    $other = P::employee();
    P::taxReady([$this->me]);
    P::closeMonth();
    $period = P::approve(P::period());
    $result = PayResult::where('employee_id', $this->me->id)->sole();
    $url = "/employee/payslips/{$result->id}";

    $this->actingAs($this->me->user)->get($url)->assertNotFound();
    P::step($period, 'publish');
    $this->actingAs($this->me->user)->get($url)->assertOk()->assertSee('4');
    expect($this->get("{$url}/pdf")->assertOk()->getContent())->toStartWith('%PDF');
    $this->get('/employee/payslips')->assertOk()->assertSee($period->code);
    $this->get('/employee/tax')->assertOk();
    $this->get('/employee/benefits')->assertOk();
    $this->actingAs($other->user)->get($url)->assertNotFound();
    $this->get("{$url}/pdf")->assertNotFound();
});

it('renders management pages and exports the bank file only for payers with the account field (UX-06)', function () {
    P::taxReady([$this->me]);
    P::closeMonth();
    $period = P::approve(P::period());
    P::step($period, 'prepare');

    $this->actingAs(P::staff())->get('/payroll')->assertOk()->assertSee($period->code);
    $this->get("/payroll/{$period->id}")->assertOk()->assertSee('4');
    $this->get('/payroll/salaries?number='.$this->me->employee_number)->assertOk();
    $this->get("/payroll/{$period->id}/bank")->assertForbidden();
    $tax = P::tax();
    $this->actingAs($tax)->get('/tax')->assertOk();
    $this->get("/tax/export?period={$period->id}")->assertOk();
    $this->get("/payroll/{$period->id}")->assertOk()->assertSee(__('pay::pay.ui.hidden'));
    $this->get('/payroll/salaries')->assertForbidden();
    $this->get("/payroll/{$period->id}/bank")->assertForbidden();
    $csv = $this->actingAs(P::finance())->get("/payroll/{$period->id}/bank")->assertOk()->streamedContent();
    expect($csv)->toContain($this->me->employee_number);
    $this->actingAs(P::actor(['BEN.view', 'BEN.reconcile', 'BEN.manage', 'BEN.maintain']))->get('/benefits')->assertOk();
    $this->get('/benefits/reconciliation')->assertOk();
});
