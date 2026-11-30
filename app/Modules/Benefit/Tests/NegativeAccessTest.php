<?php

use App\Modules\Benefit\Models\BenefitProgram;
use Tests\Support\NegativeAccess;
use Tests\Support\PayrollFixtures as P;

/* Akses negatif BEN: ROLE tanpa izin 403; SCOPE unit lain tidak dapat mengelola; URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    P::boot();
    $nobody = P::actor([]);
    $viewer = P::actor(['BEN.view'], scopes: [['unit', 999999]]);
    $scoped = P::actor(['BEN.view', 'BEN.manage'], scopes: [['unit', 999999]]);
    $unchanged = fn () => expect(BenefitProgram::count())->toBe(0);
    $payload = ['code' => 'X1', 'name' => 'x', 'basis' => 'basic', 'effective_from' => '2026-01-01', 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/benefits', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/benefits/programs', fn () => $viewer, 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/benefits/programs', fn () => $scoped, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/benefits/reconciliation', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/benefits/programs', null, 302, $payload, $unchanged),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
