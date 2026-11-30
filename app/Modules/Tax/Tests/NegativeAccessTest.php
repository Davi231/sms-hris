<?php

use App\Modules\Tax\Models\TaxRule;
use Tests\Support\NegativeAccess;
use Tests\Support\PayrollFixtures as P;

/* Akses negatif TAX: ROLE tanpa izin 403; SCOPE unit lain tidak dapat membuat aturan; URL dan ekspor tanpa izin ditolak. */

it('refuses on role, scope and direct URL', function () {
    P::boot();
    $nobody = P::actor([]);
    $viewer = P::actor(['TAX.view'], scopes: [['unit', 999999]]);
    $scoped = P::actor(['TAX.view', 'TAX.calculate'], scopes: [['unit', 999999]]);
    $unchanged = fn () => expect(TaxRule::count())->toBe(0);
    $payload = ['method' => 'manual', 'note' => 'x', 'effective_from' => '2026-01-01', 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/tax', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/tax/rules', fn () => $viewer, 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/tax/rules', fn () => $scoped, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/tax/export?period=1', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/tax/rules', null, 302, $payload, $unchanged),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
