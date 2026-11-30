<?php

use App\Modules\Billing\Models\Invoice;
use Illuminate\Support\Carbon;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\BillingFixtures as B;
use Tests\Support\NegativeAccess;

/* Akses negatif BIL: ROLE tanpa izin 403; SCOPE proyek lain 404; URL ekspor dan keputusan langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    B::boot();
    $worker = A::worker();
    $finance = B::finance();
    B::rate($finance, $worker['placement']->project_id, 1000);
    Carbon::setTestNow('2026-12-02 02:00:00');
    $invoice = B::invoice($finance, $worker['placement']->project_id);
    $nobody = B::user([]);
    $viewer = B::user(['BIL.view']);
    $elsewhere = B::user(['BIL.view', 'BIL.manage', 'BIL.export'], [['project', 999999]]);
    $unchanged = fn () => expect(Invoice::query()->sole()->getAttribute('status'))->toBe('calculated');

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/billing', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/billing/{$invoice->id}/lines/calculate", fn () => $viewer, 403, ['key' => 'n1'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/billing/{$invoice->id}", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/billing', fn () => $elsewhere, 404, ['project_id' => $worker['placement']->project_id, 'month' => '2026-10', 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/billing/{$invoice->id}/export/pdf", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/billing/{$invoice->id}/export/csv", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/billing/{$invoice->id}/export/pdf", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($elsewhere)->get('/billing')->assertOk()->assertDontSee($invoice->label());
    Carbon::setTestNow();
});
