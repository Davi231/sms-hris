<?php

use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Models\Payment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Reimbursement\Actions\ProgressClaim;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Approval\SelfApprovalException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\Rbac;
use Tests\Support\ReimbursementFixtures as R;

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    R::boot();
    $this->me = R::employee();
    $this->go = fn ($actor, $claim, string $step, array $data = []) => app(ProgressClaim::class)->handle($actor, $claim->fresh(), $step, $data, (string) Str::uuid());
});

afterEach(fn () => Carbon::setTestNow());

it('flags over limit and duplicate evidence, returns for revision, and never lets the claimant approve', function () {
    ClaimCategory::query()->where('code', 'TRANSPORT')->sole()->limits()->create(['limit_amount' => 100000, 'effective_from' => '2026-01-01']);
    $first = R::claim($this->me);
    $second = R::claim($this->me, ['amount' => '90000']);

    expect($first->getAttribute('status'))->toBe('in_review')->and($first->flags)->toBe(['over_limit'])->and($second->flags)->toBe(['duplicate_evidence'])
        ->and(fn () => R::decide($first, R::user($this->me)))->toThrow(SelfApprovalException::class);
    R::decide($second, null, 'return');
    expect($second->fresh()->getAttribute('status'))->toBe('returned')->and($second->fresh()->decision_note)->toBe('Perbaiki');
    $again = R::claim($this->me, ['amount' => '80000']);
    expect($again->flags)->toContain('duplicate_evidence');
});

it('separates approval from payment and pays one piece of evidence only once (finance)', function () {
    $claim = R::claim($this->me);
    $copy = R::claim($this->me);
    $approver = R::approver();
    Rbac::grant($approver, Rbac::role('rei-both', ['REI.view', 'REI.payment']), [['company']]);
    R::decide($claim, $approver);
    R::decide($copy);
    $finance = R::finance();

    expect(fn () => ($this->go)($approver, $claim, 'finance'))->toThrow(AuthorizationException::class);
    ($this->go)($finance, $claim, 'finance');
    expect(fn () => ($this->go)($finance, $copy, 'finance'))->toThrow(ValidationException::class)->and(fn () => ($this->go)($finance, $claim, 'paid'))->toThrow(ValidationException::class);
    ($this->go)($finance, $claim, 'paid', ['reference' => 'TRF-9']);

    expect($claim->fresh()->getAttribute('status'))->toBe('paid')->and(fn () => ($this->go)($finance, $claim, 'finance'))->toThrow(ValidationException::class)
        ->and(fn () => ($this->go)($finance, $claim, 'detach'))->toThrow(ValidationException::class);
});

it('pays through payroll instead of finance, never both, and marks it paid with the salary (UAT-REI)', function () {
    P::salary($this->me, 'GAJI | Gaji pokok | basic | 4000000 | ya');
    P::taxReady([$this->me]);
    $claim = R::claim($this->me);
    R::decide($claim);
    P::closeMonth();
    $period = P::period();
    $payroll = R::payroll();
    ($this->go)($payroll, $claim, 'payroll', ['period_id' => $period->id]);

    expect(fn () => ($this->go)(R::finance(), $claim, 'finance'))->toThrow(ValidationException::class)->and(fn () => ($this->go)($payroll, $claim, 'detach'))->toThrow(ValidationException::class);
    $period = P::approve($period);
    expect((float) PayResult::query()->where('period_id', $period->id)->sole()->net)->toBe(4125000.0);
    P::step($period, 'publish');
    P::step($period, 'prepare');
    app(RecordPayment::class)->handle(P::finance(), $period->fresh(), Payment::pluck('id')->all(), 'TRF-GAJI', 'pay-1');

    expect($claim->fresh()->getAttribute('status'))->toBe('paid')->and($claim->fresh()->payment_reference)->toBe('TRF-GAJI');
});

it('lets the employee submit and follow a claim in the portal', function () {
    $user = R::user($this->me);
    $this->actingAs($user)->post('/employee/reimbursements', ['category_id' => ClaimCategory::query()->first()->id, 'expense_date' => '2026-11-01', 'amount' => '50000', 'description' => 'Parkir', 'evidence' => R::file('http'), 'key' => 'h1'])->assertRedirect('/employee/reimbursements');
    $claim = ReimbursementClaim::query()->sole();

    $this->get('/employee/reimbursements')->assertOk()->assertSee($claim->number());
    $this->get('/employee/reimbursements/create')->assertOk();
    $this->get('/employee/reimbursements/'.$claim->id)->assertOk()->assertSee('Parkir');
    $this->get('/employee/reimbursements/'.$claim->id.'/evidence')->assertOk();
    $approver = R::approver();
    $this->actingAs($approver)->get('/reimbursements')->assertOk()->assertSee($claim->number());
    $this->get('/reimbursements/'.$claim->id)->assertOk();
    $this->post('/reimbursements/'.$claim->id.'/decide', ['decision' => 'approve', 'key' => 'h2'])->assertRedirect();
    $this->actingAs(R::finance())->get('/reimbursements/'.$claim->id)->assertOk()->assertSee(__('rei::rei.step.finance'));
    $this->get('/reimbursements/categories')->assertOk();
});
