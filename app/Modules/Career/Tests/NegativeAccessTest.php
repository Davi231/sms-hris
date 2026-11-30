<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\CareerFixtures as C;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/*
| Akses negatif CAR (UAT-CAR, UX-08): ROLE tanpa izin pelamar 403; SCOPE lamaran dan CV milik pelamar lain 404, juga lewat tautan bertanda
| tangan; URL langsung tanpa sesi ke login, CV tanpa tanda tangan ditolak.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    C::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('keeps each applicant to their own data', function () {
    $vacancy = C::published();
    $a = C::applicant();
    $b = C::applicant();
    $application = C::apply($a, $vacancy);
    $id = $application->id;
    $staff = O::user(['ATS.view', 'CAR.view']);
    $signed = URL::temporarySignedRoute('car.cv', now()->addMinutes(5), ['application' => $id]);
    $unchanged = fn () => expect($application->fresh()->getAttribute('status'))->toBe('submitted');
    $payload = ['key' => 'n1'];
    $cases = [];

    foreach (['/career/applications', "/career/applications/{$id}", '/career/profile', $signed] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $staff, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/career/applications/{$id}", fn () => $b, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', $signed, fn () => $b, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/career/applications/{$id}/withdraw", fn () => $b, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/career/applications/{$id}/withdraw", null, 302, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/career/applications/{$id}/cv", fn () => $a, 403),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($a)->get($signed)->assertOk();
    $this->actingAs($b)->get('/career/applications')->assertOk()->assertDontSee($application->reference);
});
