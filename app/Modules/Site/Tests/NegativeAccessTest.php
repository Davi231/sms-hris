<?php

use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures;
use Tests\Support\SiteFixtures as F;

/*
| Akses negatif SITE (template NegativeAccess):
|  ROLE : tanpa SITE.view/manage ditolak (403);
|  SCOPE: site di luar scope site/wilayah/proyek = 404 (detail, ubah, geofence, aktivasi, nonaktif); site bersama tidak dapat diubah satu proyek;
|         wilayah hanya dikelola scope company;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    $region = F::region('AAA');
    $mine = F::draft(null, ['name' => 'Milik Saya', 'region_id' => $region->id]);
    $other = F::active(null, ['name' => 'Milik Lain']);
    $projectA = ProjectFixtures::active();
    $projectB = ProjectFixtures::active();
    ProjectSite::create(['project_id' => $projectA->id, 'site_id' => $other->id, 'is_active' => true]);
    ProjectSite::create(['project_id' => $projectB->id, 'site_id' => $other->id, 'is_active' => true]);

    $nobody = O::user([]);
    $viewer = F::viewer();
    $bySite = F::manager([['site', $mine->id]]);
    $byRegion = F::manager([['region', $region->id]]);
    $byProject = F::manager([['project', $projectA->id]]);

    $unchanged = fn () => expect($other->fresh()->status)->toBe('active')->and($other->fresh()->name)->toBe('Milik Lain')->and(Site::count())->toBe(2)
        ->and(SiteGeofence::where('site_id', $other->id)->count())->toBe(1)->and(Region::count())->toBe(1)->and($region->fresh()->name)->toBe('Wilayah AAA');
    $id = $other->id;
    $form = ['name' => 'Diubah', 'key' => 'n1'];
    $fence = F::fence(['effective_from' => now('Asia/Jakarta')->addDays(2)->toDateString(), 'key' => 'n2']);
    $reason = ['reason' => 'percobaan', 'key' => 'n3'];
    $new = F::data(['code' => 'NOPE']) + ['pic_email' => null, 'key' => 'n4'];
    $newRegion = ['code' => 'NOPE', 'name' => 'x', 'key' => 'n5'];

    $cases = [
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/sites', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/sites/regions', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/sites/{$id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/sites', fn () => $viewer, 403, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/sites/{$id}", fn () => $viewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/sites/{$id}/geofence", fn () => $viewer, 403, $fence, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/sites/{$id}/activate", fn () => $viewer, 403, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/sites/{$id}/deactivate", fn () => $viewer, 403, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/sites/regions', fn () => $viewer, 403, $newRegion, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/sites/regions/{$region->id}", fn () => $viewer, 403, $newRegion, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/sites/{$id}", fn () => $bySite, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/sites/{$id}", fn () => $byRegion, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}", fn () => $bySite, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}/geofence", fn () => $byRegion, 404, $fence, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}/activate", fn () => $bySite, 404, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}/deactivate", fn () => $byRegion, 404, $reason, $unchanged),
        // Site dipakai proyek lain juga: pengelola satu proyek boleh melihat, tidak boleh mengubah.
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/sites/{$id}", fn () => $byProject, 200),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}", fn () => $byProject, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}/geofence", fn () => $byProject, 404, $fence, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/{$id}/deactivate", fn () => $byProject, 404, $reason, $unchanged),
        // Wilayah menentukan jangkauan akses: hanya scope company. Site baru butuh scope company/wilayah.
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/sites/regions', fn () => $byRegion, 404, $newRegion, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/sites/regions/{$region->id}", fn () => $byRegion, 404, $newRegion, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/sites', fn () => $byRegion, 404, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/sites/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/sites', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/sites/regions', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/sites/{$id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/sites', null, 302, $new, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/sites/{$id}/geofence", null, 302, $fence, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/sites/{$id}/deactivate", null, 302, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/sites/regions', null, 302, $newRegion, $unchanged),
    ];

    foreach ($cases as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('has no DELETE route for sites or regions', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'sites') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
