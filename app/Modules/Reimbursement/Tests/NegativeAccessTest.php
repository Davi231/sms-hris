<?php

use App\Modules\Reimbursement\Models\ReimbursementClaim;
use Illuminate\Support\Carbon;
use Tests\Support\NegativeAccess;
use Tests\Support\PayrollFixtures as P;
use Tests\Support\ReimbursementFixtures as R;

/* Akses negatif REI: ROLE tanpa izin 403; SCOPE site lain atau milik orang lain 404; URL bukti dan keputusan langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    R::boot();
    $me = R::employee();
    $other = R::employee();
    $claim = R::claim($me);
    $nobody = P::actor([]);
    $viewer = P::actor(['REI.view']);
    $elsewhere = P::actor(['REI.view', 'REI.approve', 'REI.payment'], scopes: [['site', 999999]]);
    $unchanged = fn () => expect(ReimbursementClaim::query()->sole()->getAttribute('status'))->toBe('in_review');
    $decide = ['decision' => 'approve', 'key' => 'neg'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/reimbursements', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/reimbursements/{$claim->id}/decide", fn () => $viewer, 403, $decide, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/reimbursements/categories', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/reimbursements/{$claim->id}", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/reimbursements/{$claim->id}/decide", fn () => $elsewhere, 404, $decide, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/reimbursements/{$claim->id}", fn () => R::user($other), 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/reimbursements/{$claim->id}/evidence", fn () => R::user($other), 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/reimbursements/{$claim->id}/evidence", fn () => R::user($me), 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/reimbursements/{$claim->id}/evidence", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    expect($this->actingAs($elsewhere)->get('/reimbursements')->assertOk()->getContent())->not->toContain($claim->number());
});
