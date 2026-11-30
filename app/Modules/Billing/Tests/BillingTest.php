<?php

use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Support\Approval\SelfApprovalException;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Rbac;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    B::boot();
    $this->w = A::worker();
    $this->project = $this->w['placement']->project_id;
    $this->finance = B::finance();
    Carbon::setTestNow('2026-12-02 02:00:00'); // invoice baru dapat dihitung sesudah bulannya berakhir
});

afterEach(fn () => Carbon::setTestNow());

it('refuses to guess a missing rate, then calculates from placements', function () {
    $invoice = B::invoice($this->finance, $this->project);
    expect($invoice->getAttribute('status'))->toBe('draft')->and($invoice->issues)->toHaveCount(1)->and($invoice->lines)->toHaveCount(0)
        ->and(fn () => B::step(B::reviewer(), $invoice, 'review'))->toThrow(ValidationException::class);

    B::rate($this->finance, $this->project, 6000000);
    $invoice = app(EditInvoice::class)->handle($this->finance, $invoice, 'calculate', [], 'c2')->fresh();
    expect($invoice->getAttribute('status'))->toBe('calculated')->and($invoice->total)->toBe(6000000)->and(fn () => B::invoice($this->finance, $this->project))->toThrow(ValidationException::class);
});

it('keeps review and approval in other hands and freezes an issued invoice when rates change (UAT-BIL)', function () {
    B::rate($this->finance, $this->project, 6000000);
    $invoice = B::invoice($this->finance, $this->project);
    Rbac::grant($this->finance, Rbac::role('bil-extra', ['BIL.review', 'BIL.approve']), [['company']]);
    expect(fn () => B::step($this->finance, $invoice, 'review'))->toThrow(AuthorizationException::class);
    B::step(B::reviewer(), $invoice, 'review');
    B::step($this->finance, $invoice, 'submit');
    expect(fn () => B::decide($invoice, $this->finance))->toThrow(SelfApprovalException::class);
    B::decide($invoice);
    B::step($this->finance, $invoice, 'issue');
    $invoice = $invoice->fresh();
    expect($invoice->number)->toBe('INV/0001/12/2026');

    B::rate($this->finance, $this->project, 9000000, '2026-11-01');
    expect($invoice->fresh()->total)->toBe(6000000)->and(fn () => app(EditInvoice::class)->handle($this->finance, $invoice, 'calculate', [], 'c3'))->toThrow(ValidationException::class)
        ->and(fn () => $invoice->lines()->first()->update(['amount' => 1]))->toThrow(RecordLockedException::class)
        ->and(fn () => $invoice->update(['total' => 1]))->toThrow(RecordLockedException::class);

    $credit = app(CreateInvoice::class)->handle($this->finance, ['source_id' => $invoice->id, 'note' => 'Sengketa'], 'adj');
    $credit = app(EditInvoice::class)->handle($this->finance, $credit, 'add', ['description' => 'Kredit', 'quantity' => '-1', 'rate' => '500000', 'reason' => 'Sengketa'], 'l1');
    expect($credit->total)->toBe(-500000)->and($invoice->fresh()->total)->toBe(6000000);
    B::step($this->finance, $invoice, 'paid', ['reference' => 'TRF']);
    expect($invoice->fresh()->getAttribute('status'))->toBe('paid')->and(fn () => B::step(B::approver(), $invoice, 'void', ['reason' => 'x']))->toThrow(ValidationException::class);
});

it('serves the pages and exports only issued invoices', function () {
    $this->actingAs($this->finance)->post('/billing/rates', ['project_id' => $this->project, 'unit' => 'person_month', 'rate' => '6000000', 'effective_from' => '2026-01-01', 'key' => 'h1'])->assertRedirect('/billing/rates');
    $this->post('/billing', ['project_id' => $this->project, 'month' => '2026-11', 'key' => 'h2'])->assertRedirect('/billing');
    $invoice = Invoice::query()->sole();
    $this->post("/billing/{$invoice->id}/lines/calculate", ['key' => 'h3'])->assertRedirect();
    $this->get('/billing')->assertOk()->assertSee($invoice->label());
    $this->get('/billing/rates')->assertOk();
    $this->get('/billing/'.$invoice->id)->assertOk();
    $this->get("/billing/{$invoice->id}/export/pdf")->assertNotFound();
    B::step(B::reviewer(), $invoice, 'review');
    B::step($this->finance, $invoice, 'submit');
    B::decide($invoice);
    B::step($this->finance, $invoice, 'issue');
    $this->actingAs($this->finance)->get('/billing/'.$invoice->id)->assertOk();
    $this->get("/billing/{$invoice->id}/export/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($this->get("/billing/{$invoice->id}/export/csv")->assertOk()->streamedContent())->toContain('6000000');
});
