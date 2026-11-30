<?php

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use App\Modules\Report\Models\ReportExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\Rbac;

/*
| E2E-05: akses negatif lintas role, site, dan field memakai role BAWAAN (matriks seed), termasuk unduh langsung dan ekspor. UX-05, UX-06.
| Angka gaji hanya contoh uji (DEC-04).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    Storage::fake('report');
    $this->seed(RbacSeeder::class);
    $this->a = P::employee();
    $this->b = P::employee();
    P::salary($this->a, 'GAJI | Gaji pokok | basic | 4111000 | ya');
    P::salary($this->b, 'GAJI | Gaji pokok | basic | 5222000 | ya');
    P::taxReady([$this->a, $this->b]);
    P::closeMonth();
    $this->period = P::approve(P::period());
    P::step($this->period, 'publish');
    P::step($this->period, 'prepare');
    $this->slipA = PayResult::query()->where('employee_id', $this->a->id)->sole();
    $this->slipB = PayResult::query()->where('employee_id', $this->b->id)->sole();
    $this->siteA = Assignment::query()->where('employee_id', $this->a->id)->sole()->site_id;
    $this->siteB = Assignment::query()->where('employee_id', $this->b->id)->sole()->site_id;

    $this->role = function (string $key, array $scopes = [['company']]): User {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::seeded($key), $scopes);

        return $user;
    };
});

afterEach(fn () => Carbon::setTestNow());

/** @param list<array{0: string, 1: string, 2: int}> $cases */
function expectStatuses(object $test, User $user, array $cases): void
{
    $test->actingAs($user);
    $got = [];
    $want = [];

    foreach ($cases as [$method, $url, $status]) {
        $got[$method.' '.$url] = $test->call($method, $url, $method === 'POST' ? ['key' => uniqid(), 'type' => 'payroll', 'period' => $test->period->id] : [])->getStatusCode();
        $want[$method.' '.$url] = $status;
    }

    expect($got)->toBe($want);
}

it('keeps payroll, tax, report, and bank data away from roles without the grant', function () {
    $period = $this->period->id;

    expectStatuses($this, ($this->role)('hr_general'), [
        ['GET', '/payroll', 403], ['GET', "/payroll/{$period}", 403], ['GET', "/payroll/{$period}/slips/{$this->slipA->id}", 403], ['GET', "/payroll/{$period}/bank", 403],
        ['GET', '/tax', 403], ['GET', '/tax/export', 403], ['GET', '/reports', 403], ['POST', '/reports/exports', 403], ['GET', '/dashboard/employees', 403],
    ]);
    expectStatuses($this, ($this->role)('hr_manager'), [['GET', '/payroll', 403], ['GET', '/reports?type=payroll&period='.$period, 404], ['POST', '/reports/exports', 403]]);
    expectStatuses($this, ($this->role)('operations_manager', [['project', Assignment::query()->where('employee_id', $this->a->id)->sole()->project_id]]), [
        ['GET', '/payroll', 403], ['GET', "/payroll/{$period}/bank", 403], ['GET', '/tax', 403], ['GET', '/reports', 403], ['GET', '/dashboard/employees/export', 403],
    ]);
    // Management: laporan boleh, nominal payroll tidak (tanpa PAY.view).
    $management = ($this->role)('management');
    expectStatuses($this, $management, [['GET', '/reports?type=workforce', 200], ['GET', '/reports?type=payroll&period='.$period, 404], ['POST', '/reports/exports', 404], ['GET', '/payroll', 403]]);
    expect(ReportExport::count())->toBe(0);
});

it('hides bank export from tax staff (UX-06) and approval or payment from the wrong payroll role', function () {
    $period = $this->period->id;
    $tax = ($this->role)('tax_staff');
    expectStatuses($this, $tax, [['GET', "/payroll/{$period}/bank", 403], ['POST', "/payroll/{$period}/payments", 403], ['POST', "/payroll/{$period}/decide", 403]]);
    $this->get("/payroll/{$period}")->assertOk()->assertDontSee('4.111.000')->assertDontSee('5.222.000');

    $staff = ($this->role)('payroll_staff');
    expectStatuses($this, $staff, [['POST', "/payroll/{$period}/decide", 403], ['POST', "/payroll/{$period}/payments", 403], ['GET', "/payroll/{$period}/bank", 403]]);
});

it('limits a site supervisor to their own site, including drill-down', function () {
    $supervisor = ($this->role)('site_supervisor', [['site', $this->siteA]]);
    expectStatuses($this, $supervisor, [['GET', '/payroll', 403], ['GET', '/tax', 403], ['GET', '/reports', 403], ['GET', '/dashboard/employees/export', 403]]);
    $this->get('/dashboard/employees')->assertOk()->assertSee($this->a->employee_number)->assertDontSee($this->b->employee_number);
    $this->get('/dashboard/employees?site='.$this->siteB)->assertOk()->assertDontSee($this->b->employee_number);
});

it('never shows another employee a slip, a download, or a management page (UX-05)', function () {
    $user = User::query()->findOrFail($this->a->user_id);
    Rbac::grant($user, Rbac::seeded('employee'), [['own']]);

    expectStatuses($this, $user, [
        ['GET', "/employee/payslips/{$this->slipA->id}", 200], ['GET', "/employee/payslips/{$this->slipB->id}", 404], ['GET', "/employee/payslips/{$this->slipB->id}/pdf", 404],
        ['GET', '/management', 403], ['GET', '/payroll', 403], ['GET', '/reports', 403], ['GET', '/dashboard/employees', 403], ['GET', '/helpdesk', 403],
        ['GET', "/people/employees/{$this->b->id}", 404],
    ]);
    $this->get('/employee/documents')->assertOk()->assertSee(route('pay.mine.show', $this->slipA))->assertDontSee(route('pay.mine.show', $this->slipB));
});
