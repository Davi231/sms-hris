<?php

use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormTemplate;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\FormFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as S;

/*
| Akses negatif FRM (template NegativeAccess):
|  ROLE : tanpa FRM.view ditolak (403); pelihat tidak mengubah apa pun; penyusun tidak menerbitkan; penerbit tidak menyusun atau menugaskan;
|         portal Employee tidak membuka Management;
|  SCOPE: berscope proyek tidak menyusun, menerbitkan, atau menugaskan di luar proyeknya (404); daftar tidak menyebut sasaran di luar scope;
|         field atau penugasan milik template lain = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('refuses on role, scope and direct URL', function () {
    $mine = P::slot();
    $other = P::slot(['name' => 'Proyek Rahasia']);
    $stranger = P::employee(['full_name' => 'Nama Rahasia']);
    P::place($stranger, $other);
    $template = F::published(data: ['code' => 'NEG-A']);
    $assignment = F::assign($template, 'project', $other['project']->id);
    F::assign($template, 'employee', $stranger->id);
    $draft = F::template(['code' => 'NEG-B']);
    $field = F::field($draft);
    $version = F::draft($draft);

    $nobody = O::user([]);
    $viewer = F::viewer();
    $admin = F::admin();
    $publisher = F::publisher();
    $employee = A::portalUser();
    $scoped = O::user(['FRM.view', 'FRM.configure', 'FRM.assign', 'FRM.publish'], [['project', $mine['project']->id]]);
    $snapshot = fn () => [FormTemplate::orderBy('id')->pluck('status')->all(), $version->fresh()->only(['status', 'name']), $draft->fresh()->draft()?->fields->pluck('label')->all(), FormAssignment::orderBy('id')->pluck('status', 'ends_on')->all(), FormAssignment::count(), FormTemplate::count()];
    $before = $snapshot();
    $unchanged = fn () => expect($snapshot())->toBe($before);

    [$t, $d, $f] = [$template->id, $draft->id, $field->id];
    $x = str_repeat('a', 64);
    $configure = [
        ['/form-templates', ['code' => 'NEG-C', 'name' => 'X', 'key' => 'n1']],
        ["/form-templates/{$t}/draft", ['key' => 'n2']],
        ["/form-templates/{$d}/draft/details", ['name' => 'Diubah', 'version' => $x, 'key' => 'n3']],
        ["/form-templates/{$d}/draft/discard", ['reason' => 'percobaan', 'version' => $x, 'key' => 'n4']],
        ["/form-templates/{$d}/fields", ['type' => 'text', 'label' => 'Sisipan', 'key' => 'n5']],
        ["/form-templates/{$d}/fields/{$f}", ['type' => 'text', 'label' => 'Diubah', 'version' => $x, 'key' => 'n6']],
        ["/form-templates/{$d}/fields/{$f}/move", ['direction' => 'up', 'version' => $x, 'key' => 'n7']],
        ["/form-templates/{$d}/fields/{$f}/remove", ['reason' => 'percobaan', 'version' => $x, 'key' => 'n8']],
    ];
    $publish = [
        ["/form-templates/{$d}/publish", ['effective_from' => S::day(), 'reason' => 'percobaan', 'version' => $x, 'key' => 'n9']],
        ["/form-templates/{$t}/retire", ['reason' => 'percobaan', 'version' => $x, 'key' => 'n10']],
    ];
    $assign = [
        ["/form-templates/{$t}/assignments", ['target_type' => 'project', 'project_id' => $other['project']->id, 'starts_on' => S::day(30), 'key' => 'n11']],
        ["/form-templates/{$t}/assignments/{$assignment->id}/end", ['ends_on' => S::day(1), 'reason' => 'percobaan', 'version' => $x, 'key' => 'n12']],
    ];

    $cases = [];
    foreach (['/form-templates', "/form-templates/{$t}", "/form-templates/{$d}/versions/{$version->id}/preview", '/form-templates/applicable', '/form-templates/create', "/form-templates/{$d}/fields/{$f}/edit"] as $url) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $nobody, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'GET', $url, fn () => $employee, 403);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'GET', $url, null, 302);
    }

    foreach ([...$configure, ...$publish, ...$assign] as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $nobody, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $viewer, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::URL, 'POST', $url, null, 302, $data, $unchanged);
    }

    foreach ($publish as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $admin, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $data, $unchanged);
    }

    foreach ($configure as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $publisher, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $data, $unchanged);
    }

    foreach ($assign as [$url, $data]) {
        $cases[] = NegativeAccess::case(NegativeAccess::ROLE, 'POST', $url, fn () => $publisher, 403, $data, $unchanged);
        $cases[] = NegativeAccess::case(NegativeAccess::SCOPE, 'POST', $url, fn () => $scoped, 404, $data, $unchanged);
    }

    $cases = [...$cases,
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/form-templates/create', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/form-templates/create', fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/form-templates/{$d}/fields/{$f}/edit", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/form-templates/{$t}/assignments", fn () => $scoped, 404, ['target_type' => 'service', 'service_type_id' => $other['project']->service_type_id, 'starts_on' => S::day(), 'key' => 'n13'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/form-templates/{$t}/assignments", fn () => $scoped, 302, ['target_type' => 'employee', 'employee_number' => $stranger->employee_number, 'starts_on' => S::day(40), 'key' => 'n14'], $unchanged),
        // Milik template lain = tidak ada.
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/form-templates/{$t}/fields/{$f}/edit", fn () => $admin, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/form-templates/{$t}/versions/{$version->id}/preview", fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/form-templates/{$d}/assignments/{$assignment->id}/end", fn () => $admin, 404, ['reason' => 'x', 'version' => $x, 'key' => 'n15'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/form-templates/99999', fn () => $viewer, 404),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }

    foreach (["/form-templates/{$t}", '/form-templates/applicable?number='.$stranger->employee_number] as $url) {
        $this->actingAs($scoped)->get($url)->assertOk()->assertDontSee('Nama Rahasia')->assertDontSee('Proyek Rahasia');
    }
});

it('has no DELETE route for forms', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'form-templates') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
