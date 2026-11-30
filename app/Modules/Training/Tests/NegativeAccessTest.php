<?php

use App\Modules\Training\Models\Certificate;
use App\Modules\Training\Models\Course;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures;
use Tests\Support\Rbac;

/* Akses negatif TRN: ROLE tanpa izin 403; SCOPE site lain atau sertifikat orang lain 404; URL unduh langsung ditolak. */

it('refuses on role, scope and direct URL', function () {
    A::boot();
    Storage::fake('training');
    $a = A::worker();
    $b = A::worker();
    $course = Course::create(['code' => 'X1', 'name' => 'x', 'provider' => 'y']);
    $certificate = Certificate::create(['employee_id' => $a['employee']->id, 'course_id' => $course->id, 'number' => 'N1', 'issued_on' => '2026-01-01', 'file_path' => 'files/x.pdf', 'file_name' => 'x.pdf', 'file_mime' => 'application/pdf', 'issued_by' => 1]);
    $nobody = OrgFixtures::user([])->fresh();
    $viewer = OrgFixtures::user(['TRN.view'])->fresh();
    $elsewhere = OrgFixtures::user(['TRN.view', 'TRN.manage', 'TRN.download'], [['site', 999999]])->fresh();
    Rbac::grant($b['user'], Rbac::role('trn-other', ['TRN.view']), [['own']]);
    $unchanged = fn () => expect(Course::count())->toBe(1);
    $payload = ['code' => 'X2', 'name' => 'x', 'provider' => 'y', 'status' => 'active', 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/training', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/training/courses', fn () => $viewer, 403, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/training/courses', fn () => $elsewhere, 404, $payload, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/training/certificates/{$certificate->id}/download", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/training/certificates/{$certificate->id}", fn () => $b['user']->fresh(), 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/training/certificates/{$certificate->id}/download", fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/training/certificates/{$certificate->id}/download", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    $this->actingAs($elsewhere)->get('/training/certificates')->assertOk()->assertDontSee('N1');
});
