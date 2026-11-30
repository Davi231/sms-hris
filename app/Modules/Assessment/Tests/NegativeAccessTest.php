<?php

use App\Modules\Assessment\Actions\AssignAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentTemplate;
use Illuminate\Support\Carbon;
use Tests\Support\CareerFixtures as C;
use Tests\Support\HiringFixtures as H;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/* Akses negatif ASM: ROLE tanpa izin 403; SCOPE penilai lain 404; URL tanpa sesi ke login. */

it('refuses on role, scope and direct URL', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $application = C::apply(C::applicant(), C::published());
    $template = app(SaveAssessmentTemplate::class)->handle(H::recruiter(), null, ['code' => 'RB1', 'name' => 'R', 'criteria' => 'A | 100 | 5'], 't1');
    $a = app(AssignAssessment::class)->handle(H::recruiter(), $application, $template, H::evaluator(), 'a1');
    $nobody = O::user([]);
    $other = H::evaluator();
    $payload = ['key' => 'n1', 'intent' => 'send', 'note' => 'x', 'decision' => 'approve'];
    $unchanged = fn () => expect($a->fresh()->getAttribute('status'))->toBe('assigned');

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/assessments/{$a->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/assessments/{$a->id}/decide", fn () => $other, 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/assessments/{$a->id}", fn () => $other, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/assessments/{$a->id}", fn () => $other, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/assessments/{$a->id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/assessments/{$a->id}", null, 302, $payload, $unchanged),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    Carbon::setTestNow();
});
