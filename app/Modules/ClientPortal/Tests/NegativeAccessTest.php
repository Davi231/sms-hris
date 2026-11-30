<?php

use App\Modules\ClientPortal\Models\Feedback;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\ClientPortalFixtures as C;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures;

/* Akses negatif CPT: ROLE tanpa izin 403; SCOPE proyek lain 404; URL internal (payroll, laporan, karyawan) ditolak untuk PIC klien. */

it('refuses on role, scope and direct URL', function () {
    A::boot();
    $a = A::worker();
    $b = A::worker(AssignmentFixtures::slot());
    $pic = C::pic([['project', $a['placement']->project_id]]);
    $viewOnly = C::pic([['project', $a['placement']->project_id]], ['PORTAL.client', 'CPT.view']);
    $foreign = Feedback::create(['project_id' => $b['placement']->project_id, 'user_id' => $pic->id, 'message' => 'x']);
    $elsewhere = OrgFixtures::user(['CPT.view', 'CPT.review'], [['project', $a['placement']->project_id]])->fresh();
    $unchanged = fn () => expect(Feedback::count())->toBe(1);

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/client/feedback', fn () => $viewOnly, 403, ['project_id' => $a['placement']->project_id, 'message' => 'x', 'key' => 'n1'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/client', fn () => $elsewhere, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/client?project='.$b['placement']->project_id, fn () => $pic, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/client-feedback/{$foreign->id}", fn () => $elsewhere, 404, ['response' => 'x', 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/payroll', fn () => $pic, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/reports', fn () => $pic, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/management', fn () => $pic, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/people/employees/{$a['employee']->id}", fn () => $pic, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/client/export', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
