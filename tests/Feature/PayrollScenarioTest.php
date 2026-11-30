<?php

use App\Modules\Payroll\Actions\CreatePayrollPeriod;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Tax\Actions\ReviewTaxPeriod;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayrollFixtures as P;

/*
| E2E-04, UAT-PAY, UX-04: dua gaji berbeda menghasilkan slip berbeda (angka contoh H.2), tax review, approval oleh orang lain, pembayaran
| dan slip; retry tidak menggandakan pembayaran; koreksi sesudah tutup lewat periode koreksi; gaji baru tidak mengubah periode tertutup.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->a = P::employee();
    $this->b = P::employee();
    P::salary($this->a, "GAJI | Gaji pokok | basic | 4500000 | ya\nTUNJ | Tunjangan | fixed | 500000 | ya\nPOT | Potongan | deduction | 300000 | tidak");
    P::salary($this->b, "GAJI | Gaji pokok | basic | 5000000 | ya\nTUNJ | Tunjangan | fixed | 250000 | ya\nPOT | Potongan | deduction | 200000 | tidak");
    P::taxReady([$this->a, $this->b]);
    P::closeMonth();
    $this->period = P::period();
    P::adjust($this->period, $this->a, 'OVERTIME', 'earning', 350000);
    P::adjust($this->period, $this->a, 'INSENTIF', 'earning', 200000);
});

afterEach(fn () => Carbon::setTestNow());

function payNet(int $period, int $employee): float
{
    return (float) PayResult::where('period_id', $period)->where('employee_id', $employee)->sole()->net;
}

it('runs two different salaries to payment and closes, then corrects through an adjustment period (E2E-04)', function () {
    $period = P::approve($this->period);
    expect([payNet($period->id, $this->a->id), payNet($period->id, $this->b->id)])->toBe([5250000.0, 5050000.0])->and($period->getAttribute('status'))->toBe('approved')
        ->and(fn () => PayResult::first()->update(['net' => '1']))->toThrow(RecordLockedException::class)
        ->and(fn () => app(CreatePayrollPeriod::class)->handle(P::staff(), ['month' => P::PERIOD], 'dup'))->toThrow(ValidationException::class);

    P::step($period, 'publish');
    P::step($period, 'prepare');
    $finance = P::finance();
    $ids = Payment::pluck('id')->all();
    expect(app(RecordPayment::class)->handle($finance, $period->fresh(), $ids, 'TRF-1', 'k1'))->toBe(2)
        ->and(app(RecordPayment::class)->handle($finance, $period->fresh(), $ids, 'TRF-1', 'k1'))->toBeNull() // kunci sama
        ->and(app(RecordPayment::class)->handle($finance, $period->fresh(), $ids, 'TRF-2', 'k2'))->toBe(0) // kunci baru: tidak dibayar lagi
        ->and(Payment::count())->toBe(2)->and(Payment::where('bank_reference', 'TRF-1')->count())->toBe(2)->and($period->fresh()->getAttribute('status'))->toBe('paid');
    P::step($period, 'reconcile');
    P::step($period, 'close');

    // Gaji baru tidak mengubah periode tertutup (UAT-PAY).
    P::salary($this->a, 'GAJI | Gaji pokok | basic | 9000000 | ya', '2026-11-01');
    expect(payNet($period->id, $this->a->id))->toBe(5250000.0)->and(fn () => P::step($period, 'reopen', reason: 'x'))->toThrow(ValidationException::class)
        ->and(fn () => $period->fresh()->update(['code' => 'X']))->toThrow(RecordLockedException::class);

    $fix = app(CreatePayrollPeriod::class)->handle(P::staff(), ['source_id' => $period->id], 'adj');
    P::adjust($fix, $this->a, 'KOREKSI', 'earning', 100000);
    P::approve($fix);
    expect(payNet($fix->id, $this->a->id))->toBe(100000.0)->and($fix->fresh()->source_id)->toBe($period->id)->and(PayResult::where('period_id', $fix->id)->count())->toBe(1);
});

it('keeps calculating, approving, and paying in different hands (UX-04)', function () {
    $staff = P::staff();
    P::step($this->period, 'cutoff', $staff);
    P::step($this->period, 'calculate', $staff);
    expect(fn () => P::step($this->period, 'review', $staff))->toThrow(AuthorizationException::class)->and(fn () => P::step($this->period, 'submit', $staff))->toThrow(ValidationException::class);
    P::step($this->period, 'review');
    expect(fn () => P::step($this->period, 'submit', $staff))->toThrow(ValidationException::class); // pajak belum direviu
    app(ReviewTaxPeriod::class)->handle(P::tax(), $this->period->id, 'r1');
    P::step($this->period, 'submit', $staff);

    $this->actingAs($staff)->post("/payroll/{$this->period->id}/decide", ['decision' => 'approve', 'key' => 'n1'])->assertForbidden();
    expect($this->period->fresh()->getAttribute('status'))->toBe('in_review')->and(fn () => P::step($this->period, 'prepare'))->toThrow(ValidationException::class);
    P::decide($this->period);
    P::step($this->period, 'reopen', $staff, 'Koreksi komponen'); // membatalkan approval
    expect($this->period->fresh()->getAttribute('status'))->toBe('open')->and($this->period->fresh()->approved_by)->toBeNull();
});
