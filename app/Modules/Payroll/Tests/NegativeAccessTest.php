<?php

use Illuminate\Support\Carbon;
use Tests\Support\NegativeAccess;
use Tests\Support\PayrollFixtures as P;

/* Akses negatif PAY: ROLE tanpa izin 403; SCOPE batch lain 404; URL, unduhan slip, dan ekspor bank tanpa sesi/izin ditolak. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-12-01 01:00:00');
    P::boot();
    $period = P::period();
    $id = $period->id;
    $nobody = P::actor([]);
    $viewer = P::actor(['PAY.view']);
    $scoped = P::actor(['PAY.view', 'PAY.calculate'], scopes: [['resource', 'batch', 999999]]);
    $unchanged = fn () => expect($period->fresh()->getAttribute('status'))->toBe('open');
    $payload = ['key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/payroll/{$id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/payroll/{$id}/cutoff", fn () => $viewer, 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/payroll/{$id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/payroll/{$id}/cutoff", fn () => $scoped, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/payroll/{$id}/bank", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/payroll/{$id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/employee/payslips/1/pdf', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    Carbon::setTestNow();
});
