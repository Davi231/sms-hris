<?php

use App\Modules\Onboarding\Actions\CreateOnboarding;
use Illuminate\Support\Carbon;
use Tests\Support\EmployeeFixtures;
use Tests\Support\HiringFixtures as H;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/* Akses negatif ONB: ROLE tanpa izin 403; SCOPE unit lain 404; URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $employee = EmployeeFixtures::draft();
    $case = app(CreateOnboarding::class)->handle(H::hr(), $employee->employee_number, '2026-11-05', 'c1');
    $nobody = O::user([]);
    $scoped = O::user(['ONB.view', 'ONB.update'], [['unit', 999999]]);
    $unchanged = fn () => expect($case->fresh()->getAttribute('status'))->toBe('draft');

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/onboarding/{$case->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/onboarding/{$case->id}/cancel", fn () => $nobody, 403, ['key' => 'n1', 'reason' => 'x'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/onboarding/{$case->id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/onboarding/{$case->id}/cancel", fn () => $scoped, 404, ['key' => 'n2', 'reason' => 'x'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/onboarding', null, 302),
    ] as $case_) {
        NegativeAccess::run($this, $case_);
    }

    $this->actingAs($scoped)->get('/onboarding')->assertOk()->assertDontSee($employee->full_name);
    Carbon::setTestNow();
});
