<?php

use App\Models\User;
use Tests\Support\HelpdeskFixtures as H;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/* Akses negatif ESS: ROLE tanpa ESS.view 403; SCOPE tidak ada parameter orang lain (URL milik orang lain 404); URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    H::boot();
    $owner = H::employee();
    $ticket = H::ticket($owner['user']);
    $other = H::employee();
    Rbac::grant($other['user'], Rbac::role('ess-neg', ['ESS.view']), [['own']]);
    $manager = User::factory()->create();
    Rbac::grant($manager, Rbac::role('ess-mgmt', ['PORTAL.management', 'ESS.view']), [['company']]);
    $plain = H::employee();

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/activity', fn () => $plain['user'], 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/employee/documents', fn () => $manager, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/helpdesk/{$ticket->id}", fn () => $other['user'], 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/employee/documents', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
