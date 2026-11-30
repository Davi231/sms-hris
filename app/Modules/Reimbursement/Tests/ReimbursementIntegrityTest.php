<?php

use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Reimbursement\Actions\CancelClaim;
use App\Modules\Reimbursement\Actions\ProgressClaim;
use App\Modules\Reimbursement\Actions\SaveClaimCategory;
use App\Modules\Reimbursement\Actions\SubmitClaim;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ClaimVersion;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\Rbac;
use Tests\Support\ReimbursementFixtures as R;

/*
| Regresi temuan review modul REI (2026-11-30): klaim tersangkut di payroll (R1), izin unduh bukti (R2), pembatalan klaim disetujui (R3),
| batas bertanggal efektif (R4), dan riwayat pengajuan (R5). Nominal hanya contoh.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    R::boot();
    $this->me = R::employee();
    $this->go = fn ($actor, $claim, string $step, array $data = []) => app(ProgressClaim::class)->handle($actor, $claim->fresh(), $step, $data, (string) Str::uuid());
});

afterEach(fn () => Carbon::setTestNow());

it('R1: releases a claim that its payroll period can never pay, and only then', function () {
    $paid = R::employee();
    P::salary($paid, 'GAJI | Gaji pokok | basic | 4000000 | ya');
    P::salary($this->me, 'GAJI | Gaji pokok | basic | 4000000 | ya');
    P::taxReady([$paid]); // pemilik klaim tanpa profil pajak: diblokir
    $claim = R::claim($this->me);
    R::decide($claim);
    P::closeMonth();
    $period = P::period();
    $payroll = R::payroll();
    ($this->go)($payroll, $claim, 'payroll', ['period_id' => $period->id]);
    $period = P::approve($period);
    P::step($period, 'prepare');

    // Belum ada pembayaran: periode masih bisa dibuka kembali, jadi klaim belum boleh dilepas.
    expect(fn () => ($this->go)($payroll, $claim, 'detach'))->toThrow(ValidationException::class);
    app(RecordPayment::class)->handle(P::finance(), $period->fresh(), Payment::pluck('id')->all(), 'TRF', 'p1');
    $elsewhere = P::actor(['PAY.view', 'PAY.adjust'], scopes: [['resource', 'batch', 999999]]);
    Rbac::grant($elsewhere, Rbac::role('rei-view-'.$elsewhere->id, ['REI.view']), [['company']]);
    expect(fn () => ($this->go)($elsewhere->fresh(), $claim, 'detach'))->toThrow(Exception::class)->and($claim->fresh()->getAttribute('status'))->toBe('payment_pending');
    ($this->go)($payroll, $claim, 'detach');

    expect($claim->fresh()->getAttribute('status'))->toBe('approved')->and($claim->fresh()->paid_key)->toBeNull();
    ($this->go)(R::finance(), $claim, 'finance');
    expect($claim->fresh()->channel)->toBe('finance');
});

it('R2: separates downloading evidence from viewing a claim', function () {
    $claim = R::claim($this->me);
    $viewer = P::actor(['REI.view']);

    $this->actingAs($viewer)->get("/reimbursements/{$claim->id}")->assertOk()->assertDontSee("/reimbursements/{$claim->id}/evidence", false);
    $this->get("/reimbursements/{$claim->id}/evidence")->assertForbidden();
    $this->actingAs(P::actor(['REI.view', 'REI.download']))->get("/reimbursements/{$claim->id}/evidence")->assertOk();
    $this->actingAs(R::user($this->me))->get("/employee/reimbursements/{$claim->id}/evidence")->assertOk(); // milik sendiri
});

it('R3: lets an approver reverse an approved, unpaid claim with a reason', function () {
    $claim = R::claim($this->me);
    R::decide($claim);
    $approver = R::approver();

    expect(fn () => ($this->go)(R::finance(), $claim, 'revoke', ['reason' => 'x']))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->go)($approver, $claim, 'revoke', ['reason' => ' ']))->toThrow(ValidationException::class);
    ($this->go)($approver, $claim, 'revoke', ['reason' => 'Bukti ternyata bukan milik pemohon']);
    expect($claim->fresh()->getAttribute('status'))->toBe('cancelled')->and($claim->fresh()->decision_note)->toContain('bukan milik');

    $second = R::claim($this->me, ['evidence' => R::file('lain')]);
    R::decide($second);
    ($this->go)(R::finance(), $second, 'finance');
    expect(fn () => ($this->go)($approver, $second, 'revoke', ['reason' => 'x']))->toThrow(ValidationException::class);
    $this->actingAs($approver)->get("/reimbursements/{$claim->id}")->assertOk();
});

it('R4: applies the category limit that was effective on the expense date', function () {
    $category = ClaimCategory::query()->where('code', 'TRANSPORT')->sole();
    $configure = R::finance();
    $save = fn (string $limit, string $from) => app(SaveClaimCategory::class)->handle($configure, ['name' => $category->name, 'limit_amount' => $limit, 'effective_from' => $from, 'status' => 'active'],
        (string) Str::uuid(), $category->fresh(), RecordVersion::of($category->fresh(), $category->limits()->get()));
    $save('100000', '2026-11-01');
    $save('500000', '2026-11-02');

    expect(R::claim($this->me, ['expense_date' => '2026-10-31', 'evidence' => R::file('a')])->flags)->not->toContain('over_limit')
        ->and(R::claim($this->me, ['expense_date' => '2026-11-01', 'evidence' => R::file('b'), 'amount' => '120000'])->flags)->toContain('over_limit')
        ->and(R::claim($this->me, ['expense_date' => '2026-11-02', 'evidence' => R::file('c'), 'amount' => '130000'])->flags)->not->toContain('over_limit')
        ->and($category->limits()->count())->toBe(2)->and(fn () => $category->limits()->first()->update(['limit_amount' => 1]))->toThrow(LogicException::class);
    $this->actingAs($configure)->get('/reimbursements/categories')->assertOk();
});

it('R5: keeps what was submitted before a resubmission', function () {
    $claim = R::claim($this->me, ['amount' => '90000']);
    R::decide($claim, null, 'return');
    app(SubmitClaim::class)->handle(R::user($this->me), ['category_id' => $claim->category_id, 'expense_date' => '2026-11-01', 'amount' => '75000', 'description' => 'Revisi', 'evidence' => R::file('baru')], 'rs1', $claim->fresh());
    $old = ClaimVersion::query()->where('claim_id', $claim->id)->sole();

    expect([$old->version, $old->amount, $old->decision_note])->toBe([1, 90000, 'Perbaiki'])->and($old->evidence_sha256)->not->toBe($claim->fresh()->evidence_sha256)
        ->and(Storage::disk('reimbursement')->exists($old->evidence_path))->toBeTrue()
        ->and(fn () => $old->update(['amount' => 1]))->toThrow(LogicException::class);
    $this->actingAs(R::user($this->me))->get("/employee/reimbursements/{$claim->id}")->assertOk()->assertSee(__('rei::rei.ui.history'))->assertSee('90.000');
});

it('lets the claimant withdraw a claim that is waiting or returned', function () {
    $cancel = app(CancelClaim::class);
    $waiting = R::claim($this->me, ['evidence' => R::file('w')]);
    $returned = R::claim($this->me, ['evidence' => R::file('r')]);
    R::decide($returned, null, 'return');
    $this->actingAs(R::user($this->me))->post("/employee/reimbursements/{$waiting->id}/cancel", ['reason' => 'Batal', 'key' => 'w1'])->assertRedirect();
    $cancel->handle(R::user($this->me), $returned->fresh(), 'Batal', 'w2');

    expect([$waiting->fresh()->getAttribute('status'), $returned->fresh()->getAttribute('status')])->toBe(['cancelled', 'cancelled']);
});
