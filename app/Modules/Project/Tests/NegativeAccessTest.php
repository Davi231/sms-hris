<?php

use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as F;

/*
| Akses negatif PRO (template NegativeAccess):
|  ROLE : tanpa PRO.view/manage ditolak (403); penyetuju tanpa PRO.manage tidak bisa mengubah;
|  SCOPE: proyek di luar scope = 404 (detail, ubah, ajukan, tutup, site, kuota); kuota proyek lain lewat proyek sendiri = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    F::sites([1 => ['name' => 'Gedung A']]);
    $setup = F::manager();
    $mine = F::active($setup, ['name' => 'Milik Saya']);
    $other = F::active($setup, ['name' => 'Milik Lain']);
    $position = F::position();
    $otherQuota = app(SaveQuota::class)->handle($setup, $other, $position, null, 3, O::today(), null, 'seed');
    $nobody = O::user([]);
    $viewer = O::user(['PRO.view']);
    $reviewer = F::reviewer();
    $scoped = F::manager([['project', $mine->id]]);
    $unchanged = fn () => expect($other->fresh()->status)->toBe('active')->and($other->fresh()->name)->toBe('Milik Lain')->and(Project::count())->toBe(2)
        ->and($otherQuota->fresh()->status)->toBe('draft')->and(ProjectQuota::count())->toBe(1)->and(ProjectSite::count())->toBe(0);
    $id = $other->id;
    $quota = ['position_id' => $position, 'quota' => 9, 'effective_from' => O::today(4), 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/projects', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/projects/{$id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/projects', fn () => $viewer, 403, ['code' => 'NOPE', 'key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}", fn () => $viewer, 403, ['name' => 'Diubah', 'key' => 'n3'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}", fn () => $reviewer, 403, ['name' => 'Diubah', 'key' => 'n4'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}/closing", fn () => $reviewer, 403, ['reason' => 'x', 'key' => 'n5'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}/sites", fn () => $viewer, 403, ['site_id' => 1, 'key' => 'n6'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}/quotas", fn () => $viewer, 403, $quota, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/projects/{$id}/quotas/{$otherQuota->id}/submit", fn () => $viewer, 403, ['key' => 'n7'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/projects/{$id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}", fn () => $scoped, 404, ['name' => 'Diubah', 'key' => 'n8'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/submit", fn () => $scoped, 404, ['key' => 'n9'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/closing", fn () => $scoped, 404, ['reason' => 'x', 'key' => 'n10'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/close", fn () => $scoped, 404, ['reason' => 'x', 'acknowledge' => '1', 'key' => 'n11'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/sites", fn () => $scoped, 404, ['site_id' => 1, 'key' => 'n12'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/sites/1/unlink", fn () => $scoped, 404, ['key' => 'n13'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$id}/quotas", fn () => $scoped, 404, $quota, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/projects/{$mine->id}/quotas/{$otherQuota->id}/submit", fn () => $scoped, 404, ['key' => 'n14'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/projects/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/projects', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/projects/{$id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/projects', null, 302, ['code' => 'NOPE', 'key' => 'n15'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/projects/{$id}/closing", null, 302, ['reason' => 'x', 'key' => 'n16'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/projects/{$id}/quotas", null, 302, $quota, $unchanged),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('has no DELETE route for projects', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'projects') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
