<?php

use App\Models\User;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures;
use Tests\Support\Rbac;
use Tests\Support\SiteFixtures as F;
use Tests\Support\Version as V;

/*
| UI-SITE-01 (`/sites`, portal Management): daftar + filter, detail (profil, lokasi, proyek, riwayat), wilayah, dan filter site di daftar proyek.
*/

beforeEach(fn () => F::boot());

/** @return list<string> nama site pada kartu daftar */
function siteTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);
    $titles = array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);

    return array_values(array_diff($titles, [__('site::site.ui.add')]));
}

describe('directory', function () {
    it('lists by scope with filters, and tells empty apart from no results', function () {
        $region = F::region('AAA', ['name' => 'Wilayah Barat']);
        $alfa = F::active(null, ['code' => 'ALFA', 'name' => 'Site Alfa', 'region_id' => $region->id]);
        F::draft(null, ['code' => 'BETA', 'name' => 'Site Beta', 'timezone' => 'Asia/Makassar']);
        $viewer = F::viewer();
        $titles = fn (array $query = [], $user = null) => siteTitles($this->actingAs($user ?? $viewer)->get(route('site.index', $query)));

        expect($titles())->toBe(['Site Alfa', 'Site Beta'])
            ->and($titles(['status' => 'draft']))->toBe(['Site Beta'])
            ->and($titles(['region' => $region->id]))->toBe(['Site Alfa'])
            ->and($titles(['timezone' => 'Asia/Makassar']))->toBe(['Site Beta'])
            ->and($titles(['mode' => 'fixed']))->toBe(['Site Alfa'])
            ->and($titles(['search' => 'bet']))->toBe(['Site Beta'])
            ->and($titles([], F::viewer([['site', $alfa->id]])))->toBe(['Site Alfa']);

        $this->actingAs($viewer)->get(route('site.index', ['search' => 'tidak-ada']))->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs(F::viewer([['site', 999999]]))->get(route('site.index'))->assertSee(__('site::site.ui.empty_title'));
        $this->actingAs($viewer)->get(route('site.index'))->assertDontSee(__('site::site.ui.save_draft'));
    });

    it('creates a draft through the page and shows errors inline', function () {
        $manager = F::manager();
        $region = F::region('AAA');
        $pic = User::factory()->create(['email' => 'pic@example.test']);
        $form = ['code' => 'NEW1', 'name' => 'Site Baru', 'address' => 'Jalan Baru 2', 'timezone' => 'Asia/Jayapura', 'region_id' => $region->id, 'pic_email' => 'pic@example.test', 'key' => 'c1'];

        $this->actingAs($manager)->get(route('site.index'))->assertSee(__('site::site.ui.save_draft'))->assertSee('WIT');
        $this->actingAs($manager)->post(route('site.store'), $form)->assertSessionHas('feedback.type', 'success')->assertRedirect();
        $site = Site::sole();
        expect($site->status)->toBe('draft')->and($site->pic_user_id)->toBe($pic->id);

        $this->actingAs($manager)->post(route('site.store'), ['key' => 'c2'] + $form)->assertSessionHasErrors('code');
        $this->actingAs($manager)->post(route('site.store'), ['key' => 'c3', 'code' => 'NEW2', 'pic_email' => 'siapa@example.test'] + $form)->assertSessionHasErrors('pic_email');
    });

    it('offers a regional manager only their own region when creating', function () {
        $mine = F::region('AAA', ['name' => 'Wilayah Saya']);
        F::region('BBB', ['name' => 'Wilayah Lain']);

        $this->actingAs(F::manager([['region', $mine->id]]))->get(route('site.index'))->assertSee(__('site::site.ui.save_draft'))->assertSee('Wilayah Saya')->assertDontSee('Wilayah Lain');
        $this->actingAs(F::manager([['site', 1]]))->get(route('site.index'))->assertDontSee(__('site::site.ui.save_draft'));
    });
});

describe('detail', function () {
    it('walks a site from draft to inactive through the pages', function () {
        $manager = O::user(['SITE.view', 'SITE.manage', 'PRO.view']);
        $site = F::draft($manager, ['name' => 'Gedung Contoh']);
        $show = fn (string $tab = 'profile') => $this->actingAs($manager)->get(route('site.show', [$site, 'tab' => $tab]))->assertOk();

        $show('location')->assertSee(__('site::site.ui.location_none_title'))->assertSee(__('site::site.ui.publish_location'));
        $this->actingAs($manager)->post(route('site.geofence', $site), ['version' => V::of($site->geofences()->get())] + F::fence(['latitude' => '', 'key' => 'g0']))->assertSessionHasErrors('latitude');
        $this->actingAs($manager)->post(route('site.geofence', $site), ['version' => V::of($site->geofences()->get())] + F::fence(['radius_m' => 150, 'key' => 'g1']))->assertSessionHas('feedback.type', 'success');

        $show('location')->assertSee('150')->assertSee('<svg', false)->assertSee('https://www.openstreetmap.org/?mlat=-6.2&amp;mlon=106.8166667', false)->assertSee('noopener', false)->assertSee(__('site::site.ui.open_map_note'));
        $show()->assertSee(__('site::site.ui.activate'));

        $this->actingAs($manager)->post(route('site.activate', $site), ['key' => 'a0'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('site.activate', $site), ['reason' => 'Siap dipakai', 'key' => 'a1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($manager)->post(route('site.update', $site), ['version' => V::of($site)] + ['name' => 'Gedung Diubah', 'key' => 'u1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($manager)->post(route('site.update', $site), ['version' => V::of($site)] + ['timezone' => 'Asia/Jayapura', 'key' => 'u2'])->assertSessionHasErrors('timezone');

        $project = ProjectFixtures::active();
        ProjectSite::create(['project_id' => $project->id, 'site_id' => $site->id, 'is_active' => true]);
        $show()->assertSee(__('site::site.ui.deactivate_impact', ['projects' => 1, 'quotas' => 0]));

        $this->actingAs($manager)->post(route('site.deactivate', $site), ['reason' => 'Tidak dipakai', 'key' => 'd1'])->assertSessionHas('feedback.type', 'success');
        $show()->assertDontSee(__('site::site.ui.edit'))->assertSee('Tidak dipakai');
        $show('location')->assertSee('150')->assertDontSee(__('site::site.ui.publish_location'));
        $show('history')->assertSee('Siap dipakai')->assertSee('Tidak dipakai')->assertSee('Gedung Diubah');
    });

    it('shows a mobile site without coordinates or a map link', function () {
        $site = F::active(null, [], ['mode' => 'mobile']);

        $this->actingAs(F::viewer())->get(route('site.show', [$site, 'tab' => 'location']))->assertOk()->assertSee(__('site::site.mode.mobile'))->assertSee(__('site::site.ui.mobile_note'))
            ->assertDontSee('openstreetmap', false)->assertDontSee(__('site::site.ui.publish_location'));
    });

    it('hides forms and actions from a viewer and from a project manager of a shared site', function () {
        $site = F::active();
        $a = ProjectFixtures::active();
        $b = ProjectFixtures::active();
        ProjectSite::create(['project_id' => $a->id, 'site_id' => $site->id, 'is_active' => true]);
        ProjectSite::create(['project_id' => $b->id, 'site_id' => $site->id, 'is_active' => true]);

        foreach ([F::viewer(), F::manager([['project', $a->id]])] as $user) {
            $this->actingAs($user)->get(route('site.show', $site))->assertOk()->assertDontSee(__('site::site.ui.edit'))->assertDontSee(__('site::site.ui.deactivate'));
        }
    });

    it('lists only the projects the user may view, without hinting how many others exist', function () {
        $site = F::active();
        $empty = F::active();
        $mine = ProjectFixtures::active(null, ['name' => 'Proyek Terlihat']);
        $hidden = ProjectFixtures::active(null, ['name' => 'Proyek Tersembunyi']);
        ProjectSite::create(['project_id' => $mine->id, 'site_id' => $site->id, 'is_active' => true]);
        ProjectSite::create(['project_id' => $hidden->id, 'site_id' => $site->id, 'is_active' => true]);
        $tab = fn ($user, $s) => $this->actingAs($user)->get(route('site.show', [$s, 'tab' => 'projects']))->assertOk();

        $one = F::viewer();
        Rbac::grant($one, Rbac::role('pro-one-'.$one->id, ['PRO.view']), [['project', $mine->id]]);
        $tab($one, $site)->assertSee('Proyek Terlihat')->assertDontSee('Proyek Tersembunyi')->assertSee(__('site::site.ui.projects_scoped'));

        // Tanpa akses proyek: halaman sama saja, ada atau tidak ada proyek yang memakai site.
        $none = F::viewer();
        foreach ([$site, $empty] as $s) {
            $tab($none, $s)->assertDontSee('Proyek Terlihat')->assertSee(__('site::site.ui.projects_scoped'))->assertDontSee(__('site::site.ui.projects_none_title'));
        }

        $everything = O::user(['SITE.view', 'PRO.view']);
        $tab($everything, $site)->assertSee('Proyek Terlihat')->assertSee('Proyek Tersembunyi')->assertDontSee(__('site::site.ui.projects_scoped'));
        $tab($everything, $empty)->assertSee(__('site::site.ui.projects_none_title'));
    });

    it('counts only projects and quotas within access in the deactivation warning', function () {
        $site = F::active();
        $position = ProjectFixtures::position();
        $mine = ProjectFixtures::active();
        $hidden = ProjectFixtures::active();
        foreach ([$mine, $hidden] as $project) {
            ProjectSite::create(['project_id' => $project->id, 'site_id' => $site->id, 'is_active' => true]);
            ProjectFixtures::quota($project, $position, 2, null, $site->id);
        }

        $manager = F::manager();
        Rbac::grant($manager, Rbac::role('pro-one-'.$manager->id, ['PRO.view']), [['project', $mine->id]]);

        $this->actingAs($manager)->get(route('site.show', $site))->assertSee(__('site::site.ui.deactivate_impact', ['projects' => 1, 'quotas' => 1]));
        $this->actingAs(O::user(['SITE.view', 'SITE.manage', 'PRO.view']))->get(route('site.show', $site))->assertSee(__('site::site.ui.deactivate_impact', ['projects' => 2, 'quotas' => 2]));
    });

    it('renders in English', function () {
        $site = F::active();
        $viewer = F::viewer();
        $viewer->forceFill(['locale' => 'en'])->save();

        $this->actingAs($viewer)->get(route('site.show', [$site, 'tab' => 'location']))->assertOk()->assertSee('Fixed location')->assertSee('Open in map');
    });
});

describe('regions', function () {
    it('lets a company-wide manager add, rename, and deactivate regions', function () {
        $manager = F::manager();

        $this->actingAs($manager)->get(route('site.regions'))->assertOk()->assertSee(__('site::site.ui.regions_empty_title'))->assertSee(__('site::site.ui.add_region'));
        $this->actingAs($manager)->post(route('site.regions.store'), ['code' => 'jkt', 'name' => 'Jakarta', 'key' => 'r1'])->assertSessionHas('feedback.type', 'success');
        $region = Region::sole();
        $this->actingAs($manager)->post(route('site.regions.update', $region), ['version' => V::of($region)] + ['name' => 'Jabodetabek', 'is_active' => '0', 'key' => 'r2'])->assertSessionHas('feedback.type', 'success');

        expect($region->fresh()->name)->toBe('Jabodetabek')->and($region->fresh()->is_active)->toBeFalse();
        $this->actingAs(F::viewer())->get(route('site.regions'))->assertSee('Jabodetabek')->assertDontSee(__('site::site.ui.add_region'));
        $this->actingAs(F::manager([['region', $region->id]]))->get(route('site.regions'))->assertDontSee(__('site::site.ui.add_region'));
    });

    it('shows a regional user only their own regions', function () {
        $mine = F::region('AAA', ['name' => 'Wilayah Saya']);
        F::region('BBB', ['name' => 'Wilayah Lain']);

        $this->actingAs(F::viewer([['region', $mine->id]]))->get(route('site.regions'))->assertSee('Wilayah Saya')->assertDontSee('Wilayah Lain');
    });
});

describe('connections', function () {
    it('shows the Sites tab next to clients and projects', function () {
        $user = O::user(['SITE.view', 'PRO.view']);

        $this->actingAs($user)->get(route('pro.index'))->assertSee(route('site.index'), false)->assertSee(__('common.clients.sites'));
        $this->actingAs($user)->get(route('site.index'))->assertSee(route('pro.index'), false);
        $this->actingAs(O::user(['PRO.view']))->get(route('pro.index'))->assertDontSee(route('site.index'), false);
    });

    it('filters the project list by site, offering only sites used by visible projects', function () {
        $site = F::active(null, ['name' => 'Gedung Filter']);
        F::active(null, ['name' => 'Gedung Tak Terpakai']);
        $with = ProjectFixtures::active(null, ['name' => 'Proyek Dengan Site']);
        ProjectFixtures::active(null, ['name' => 'Proyek Tanpa Site']);
        ProjectSite::create(['project_id' => $with->id, 'site_id' => $site->id, 'is_active' => true]);
        $viewer = O::user(['PRO.view']);

        $this->actingAs($viewer)->get(route('pro.index'))->assertSee('Gedung Filter')->assertDontSee('Gedung Tak Terpakai');
        $this->actingAs($viewer)->get(route('pro.index', ['site' => $site->id]))->assertSee('Proyek Dengan Site')->assertDontSee('Proyek Tanpa Site');
        $this->actingAs(O::user(['PRO.view'], [['project', 999999]]))->get(route('pro.index'))->assertDontSee('Gedung Filter');
    });

    it('stores no geofence when the publish request is rejected', function () {
        $site = F::draft();

        $this->actingAs(F::manager())->post(route('site.geofence', $site), ['version' => V::of($site->geofences()->get())] + F::fence(['radius_m' => 0, 'key' => 'g1']))->assertSessionHasErrors('radius_m');
        expect(SiteGeofence::count())->toBe(0);
    });
});
