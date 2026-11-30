<?php

use Illuminate\Support\Carbon;
use Tests\Support\CareerFixtures as C;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/* Akses negatif lowongan: ROLE tanpa izin 403; SCOPE di luar penugasan 404; URL langsung tanpa sesi ke login; tanpa perubahan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    C::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $vacancy = C::draft(['title' => 'Lowongan Rahasia']);
    $v = $vacancy->id;
    $nobody = O::user([]);
    $viewer = O::user(['ATS.view']);
    $scoped = O::user(['ATS.view', 'ATS.update', 'ATS.submit'], [['resource', 'vacancy', 999999]]);
    $unchanged = fn () => expect($vacancy->fresh()->getAttribute('status'))->toBe('draft')->and($vacancy->fresh()->title)->toBe('Lowongan Rahasia');
    $payload = ['version' => str_repeat('a', 64), 'key' => 'n1', 'reason' => 'x', 'decision' => 'approve'] + C::data(['title' => 'Diubah']);
    $cases = [];

    foreach (['/recruitment', "/recruitment/{$v}", '/recruitment/create'] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach (["/recruitment/{$v}", "/recruitment/{$v}/submit", "/recruitment/{$v}/close", "/recruitment/{$v}/decide", '/recruitment'] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $payload, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $payload, $unchanged);
    }

    foreach (["/recruitment/{$v}", "/recruitment/{$v}/submit"] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $payload, $unchanged);
    }

    $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/recruitment/{$v}", fn () => $scoped, 404);

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($scoped)->get('/recruitment')->assertOk()->assertDontSee('Lowongan Rahasia');
});
