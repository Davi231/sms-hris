<?php

use App\Models\User;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as F;

/*
| Akses negatif ORG (template NegativeAccess):
|  ROLE : tanpa ORG.view/create/update/submit ditolak (403); penyetuju tanpa hak ubah tidak bisa mengubah;
|  SCOPE: unit/jabatan di luar scope = 404 (detail, versi baru, ajukan); atasan di luar scope tidak terlihat;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    $a = F::unit('SCOPEA');
    $b = F::unit('SCOPEB');
    $position = F::position('POSB', $b->id);
    $hr = F::hr();
    $draftB = F::unitDraft($hr, ['name' => 'Scopeb 2', 'effective_from' => F::today(3)], $b);
    $nobody = F::user([]);
    $viewer = F::user(['ORG.view']);
    $manager = F::manager();
    $scopedA = F::hr([['unit', $a->id]]);
    $unchanged = fn () => expect(OrgUnitVersion::where('unit_id', $b->id)->count())->toBe(2)->and(OrgUnit::count())->toBe(2)->and($draftB->fresh()->status)->toBe('draft');
    $form = ['name' => 'X', 'is_active' => '1', 'effective_from' => F::today(9), 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/people/organization', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/people/organization/units/{$b->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/people/organization/units', fn () => $viewer, 403, ['code' => 'NOPE', 'type' => 'department', 'name' => 'x', 'effective_from' => F::today(2), 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/organization/units/{$b->id}/versions", fn () => $viewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/organization/units/{$b->id}/versions", fn () => $manager, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/people/organization/positions', fn () => $viewer, 403, ['code' => 'NOPE', 'name' => 'x', 'unit_id' => $b->id, 'level' => 1, 'effective_from' => F::today(2), 'key' => 'n3'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/people/organization/supervisors', fn () => $viewer, 403, ['subject_email' => 'a@b.test', 'effective_from' => F::today(2), 'key' => 'n4'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/people/organization/changes/unit/{$draftB->id}/submit", fn () => $viewer, 403, ['key' => 'n5'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/people/organization/units/{$b->id}", fn () => $scopedA, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/people/organization/positions/{$position->id}", fn () => $scopedA, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/organization/units/{$b->id}/versions", fn () => $scopedA, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/organization/positions/{$position->id}/versions", fn () => $scopedA, 404, ['name' => 'x', 'unit_id' => $b->id, 'level' => 1, 'is_active' => '1', 'effective_from' => F::today(9), 'key' => 'n6'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/people/organization/changes/unit/{$draftB->id}/submit", fn () => $scopedA, 404, ['key' => 'n7'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/people/organization/changes/unit/99999/submit', fn () => $scopedA, 404, ['key' => 'n8']),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/people/organization/units/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/people/organization', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/people/organization/units/{$b->id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/people/organization/units', null, 302, ['code' => 'NOPE', 'key' => 'n9'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/people/organization/changes/unit/{$draftB->id}/submit", null, 302, ['key' => 'n10'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/people/organization/supervisors', null, 302, ['key' => 'n11']),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('does not reveal supervisor links outside the viewer scope', function () {
    [$a, $b] = [User::factory()->create(['name' => 'Rahasia Bawahan']), User::factory()->create()];
    F::supervise($a->id, $b->id);
    $unitScoped = F::hr([['unit', F::unit('UU')->id]]);

    $this->actingAs($unitScoped)->get(route('org.index', ['tab' => 'supervisors']))->assertOk()->assertDontSee('Rahasia Bawahan');
});
