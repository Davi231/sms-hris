<?php

use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\SavePayAdjustment;
use App\Modules\Payroll\Models\PayInput;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayRevision;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\Rbac;

/*
| Regresi temuan review modul PAY (2026-11-30): scope hak field (K1, K2), pemisahan tugas (K3, K4), cakupan karyawan (U1, U4),
| pembayaran ganda (U2), periode bertumpang tindih (U3), dan riwayat perhitungan (U6). Angka hanya contoh.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->a = P::employee();
    $this->b = P::employee();
    P::salary($this->a, 'GAJI | Gaji pokok | basic | 4111000 | ya', '2026-01-01');
    P::salary($this->b, 'GAJI | Gaji pokok | basic | 5222000 | ya', '2026-01-01');
    P::taxReady([$this->a, $this->b]);
    P::closeMonth();
    $this->adjust = fn ($actor, $period, array $data = []) => app(SavePayAdjustment::class)->handle($actor, $period->fresh(),
        $data + ['employee_number' => $this->a->employee_number, 'code' => 'BONUS', 'name' => 'Bonus', 'kind' => 'earning', 'amount' => '100000', 'reason' => 'Contoh'], 'adj-'.uniqid());
    /* Sampai diajukan, oleh pelaku bawaan yang terpisah. */
    $this->toReview = function ($period) {
        P::step($period, 'cutoff');
        P::step($period, 'calculate');
        app(ReviewTaxPeriod::class)->handle(P::tax(), $period->id, 'rv-'.uniqid());
        P::step($period, 'review');
        P::step($period, 'submit');

        return $period->fresh();
    };
});

afterEach(fn () => Carbon::setTestNow());

it('K1: never combines a salary grant from one scope with a view grant from another', function () {
    $period = P::approve(P::period());
    P::step($period, 'prepare');
    $slip = PayResult::query()->where('employee_id', $this->a->id)->sole();

    // Hak gaji dan rekening hanya untuk batch lain; hak lihat, ubah, atau bayar tanpa field untuk seluruh perusahaan.
    $combine = function (array $permissions) {
        $user = P::actor($permissions, ['employee.salary' => 'edit', 'employee.bank_account' => 'view'], [['resource', 'batch', 999999]]);
        Rbac::grant($user, Rbac::role('wide-'.$user->id, ['PORTAL.management', ...$permissions]), [['company']]);

        return $user->fresh();
    };
    $mixed = $combine(['PAY.view', 'PAY.adjust']);
    $payer = $combine(['PAY.view', 'PAY.payment']);
    app(AccessEvaluator::class)->flush();

    $this->actingAs($mixed)->get("/payroll/{$period->id}")->assertOk()->assertDontSee('4.111.000');
    $this->get("/payroll/{$period->id}/slips/{$slip->id}")->assertForbidden();
    $this->actingAs($payer)->get("/payroll/{$period->id}/bank")->assertForbidden();

    $open = app(CreatePayrollPeriod::class)->handle(P::staff(), ['month' => '2026-12'], 'open');
    expect(fn () => ($this->adjust)($mixed, $open))->toThrow(HttpException::class);
});

it('K2: shows a salary structure only to a grant whose scope covers that employee', function () {
    $outside = P::actor(['PAY.view'], ['employee.salary' => 'view'], [['unit', 999999]]);
    $batch = P::actor(['PAY.view'], ['employee.salary' => 'view'], [['resource', 'batch', 999999]]);

    foreach ([$outside, $batch] as $user) {
        $this->actingAs($user)->get('/payroll/salaries?number='.$this->a->employee_number)->assertNotFound();
    }

    $this->actingAs(P::staff())->get('/payroll/salaries?number='.$this->a->employee_number)->assertOk()->assertSee('4.111.000');
});

it('K3: refuses approval by whoever added or removed an adjustment in the run', function () {
    $both = P::actor(['PAY.view', 'PAY.adjust', 'PAY.approve'], ['employee.salary' => 'edit']);
    $period = P::period();
    ($this->adjust)($both, $period);
    $period = ($this->toReview)($period);

    expect(fn () => P::decide($period, $both))->toThrow(ValidationException::class)->and($period->fresh()->getAttribute('status'))->toBe('in_review');
    $this->actingAs($both)->get("/payroll/{$period->id}")->assertOk()->assertDontSee(__('pay::pay.ui.approve'));
    P::decide($period);
    expect($period->fresh()->getAttribute('status'))->toBe('approved');

    // Mencabut komponen juga mengubah run.
    $other = app(CreatePayrollPeriod::class)->handle(P::staff(), ['month' => '2026-12'], 'dec');
    ($this->adjust)(P::staff(), $other);
    $row = ($this->adjust)(P::staff(), $other, ['code' => 'KEDUA']);
    app(SavePayAdjustment::class)->handle($both, $other->fresh(), ['remove' => $row->id], 'rm');
    $other = ($this->toReview)($other);
    expect(fn () => P::decide($other, $both))->toThrow(ValidationException::class);
});

it('K3: keeps payment away from whoever approved or prepared the figures', function () {
    $boss = P::actor(['PAY.view', 'PAY.approve', 'PAY.payment'], ['employee.salary' => 'view', 'employee.bank_account' => 'view']);
    $period = ($this->toReview)(P::period());
    P::decide($period, $boss);

    expect(fn () => P::step($period, 'prepare', $boss))->toThrow(ValidationException::class);
    P::step($period, 'prepare');
    $ids = Payment::pluck('id')->all();
    expect(fn () => app(RecordPayment::class)->handle($boss, $period->fresh(), $ids, 'TRF', 'p1'))->toThrow(ValidationException::class)
        ->and(Payment::where('status', 'paid')->count())->toBe(0);
    $this->actingAs($boss)->get("/payroll/{$period->id}/bank")->assertForbidden();
});

it('K4: requires the salary field to approve, also from the shared approval inbox', function () {
    $blind = P::actor(['PAY.view', 'PAY.approve']);
    $period = ($this->toReview)(P::period());

    expect(fn () => P::decide($period, $blind))->toThrow(ValidationException::class)->and($period->fresh()->getAttribute('status'))->toBe('in_review');
});

it('U1: pays people who left during the period and skips those who left before it', function () {
    $c = P::employee();
    $d = P::employee();
    $c->update(['join_date' => '2026-01-01']);
    $d->update(['join_date' => '2026-01-01']);
    P::salary($c, 'GAJI | Gaji pokok | basic | 3000000 | ya', '2026-01-01');
    P::salary($d, 'GAJI | Gaji pokok | basic | 3000000 | ya', '2026-01-01');
    $this->a->update(['status' => 'inactive', 'deactivated_at' => '2026-11-20 01:00:00']); // keluar di tengah periode
    $c->update(['status' => 'inactive', 'deactivated_at' => '2026-10-15 01:00:00']);       // keluar sebelum periode
    $d->update(['status' => 'inactive', 'deactivated_at' => '2026-11-05 01:00:00']);       // akses dicabut terlambat ...
    OffboardingCase::query()->create(['employee_id' => $d->id, 'type' => 'resign', 'effective_date' => '2026-10-31', 'reason' => 'x', 'status' => 'clearance', 'created_by' => 1]); // ... hari kerja terakhir Oktober
    $period = P::period();
    P::step($period, 'cutoff');
    P::step($period, 'calculate');

    expect(PayInput::query()->where('period_id', $period->id)->pluck('employee_id')->sort()->values()->all())->toBe([$this->a->id, $this->b->id])
        ->and(collect(PayResult::query()->where('employee_id', $this->a->id)->sole()->issues)->pluck('key'))->toContain('left_in_period');
});

it('U4: lists an employee without a salary structure as blocked instead of dropping them', function () {
    $c = P::employee();
    $c->update(['join_date' => '2026-01-01']);
    $new = P::employee(); // bergabung sesudah periode: tidak tercantum
    $period = P::period();
    P::step($period, 'cutoff');
    P::step($period, 'calculate');
    $row = PayResult::query()->where('employee_id', $c->id)->sole();

    expect(PayResult::query()->where('employee_id', $new->id)->exists())->toBeFalse()->and($row->status)->toBe('blocked')->and(collect($row->issues)->pluck('key')->all())->toBe(['no_salary'])
        ->and(PayResult::query()->where('status', 'ok')->count())->toBe(2);
    $this->actingAs(P::staff())->get("/payroll/{$period->id}")->assertOk()->assertSee(__('pay::pay.issue.no_salary'));
});

it('U2: blocks reopening after a bank export until finance voids the file', function () {
    $period = P::approve(P::period());
    P::step($period, 'prepare');
    $finance = P::finance();
    $this->actingAs($finance)->get("/payroll/{$period->id}/bank")->assertOk()->streamedContent();
    $references = Payment::pluck('reference')->all();

    expect(fn () => P::step($period, 'reopen', reason: 'Koreksi'))->toThrow(ValidationException::class)->and(Payment::pluck('reference')->all())->toBe($references)
        ->and(fn () => P::step($period, 'void_export', $finance))->toThrow(ValidationException::class);
    P::step($period, 'void_export', $finance, 'File tidak diunggah ke bank');
    P::step($period, 'reopen', reason: 'Koreksi');

    expect($period->fresh()->getAttribute('status'))->toBe('open')
        ->and(collect(PayRevision::query()->where('period_id', $period->id)->latest('id')->first()->data['payments'])->pluck('reference')->all())->toBe($references);
});

it('U6: keeps the previous results when figures are calculated again', function () {
    $period = P::approve(P::period());
    P::step($period, 'reopen', reason: 'Koreksi');
    ($this->adjust)(P::staff(), $period);
    P::step($period, 'cutoff');
    P::step($period, 'calculate');

    $archived = PayRevision::query()->where('period_id', $period->id)->where('event', 'reopen')->sole();
    expect(collect($archived->data['results'])->firstWhere('employee_id', $this->a->id)['net'])->toBe('4111000')
        ->and((float) PayResult::query()->where('employee_id', $this->a->id)->sole()->net)->toBe(4211000.0)
        ->and(fn () => $archived->update(['event' => 'x']))->toThrow(LogicException::class);
});

it('U3: refuses a regular period whose dates overlap another one', function () {
    P::period();
    $create = fn (array $data) => app(CreatePayrollPeriod::class)->handle(P::staff(), $data, 'c-'.uniqid());

    expect(fn () => $create(['month' => '2026-12', 'start' => '2026-11-01', 'end' => '2026-11-30']))->toThrow(ValidationException::class)
        ->and(fn () => $create(['month' => '2026-12', 'start' => '2026-11-30', 'end' => '2026-12-31']))->toThrow(ValidationException::class)
        ->and($create(['month' => '2026-12'])->code)->toBe('2026-12');
});
