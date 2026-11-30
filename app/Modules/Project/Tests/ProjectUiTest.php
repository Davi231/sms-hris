<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as F;
use Tests\Support\Version as V;

/*
| UI-PRO-01 (/projects): direktori + filter + scope, buat -> ajukan -> setujui lewat halaman persetujuan, kuota, site, penutupan, riwayat.
*/

beforeEach(fn () => F::boot());

function projectTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);
    $titles = array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);

    return array_values(array_diff($titles, [__('pro::pro.ui.add')]));
}

function approveLatest($test, string $type): void
{
    $request = ApprovalRequest::where('transaction_type', $type)->latest('id')->first();
    $test->actingAs(F::reviewer())->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'ui-'.uniqid(), 'version' => $request->lock_version])->assertSessionHas('feedback.type', 'success');
}

describe('directory', function () {
    it('lists by scope with filters and empty states', function () {
        $client = F::client(['name' => 'PT Satu']);
        $a = F::active(null, ['code' => 'AAA', 'name' => 'Proyek Alfa', 'client_id' => $client->id]);
        F::draft(null, ['code' => 'BBB', 'name' => 'Proyek Beta', 'service_type_id' => F::service('SERVICE_GUARD'), 'start_date' => O::today(100), 'end_date' => O::today(200)]);
        $viewer = O::user(['PRO.view']);
        $titles = fn (array $query = [], $user = null) => projectTitles($this->actingAs($user ?? $viewer)->get(route('pro.index', $query)));

        expect($titles())->toBe(['Proyek Alfa', 'Proyek Beta'])
            ->and($titles(['status' => 'draft']))->toBe(['Proyek Beta'])
            ->and($titles(['client' => $client->id]))->toBe(['Proyek Alfa'])
            ->and($titles(['service' => F::service('SERVICE_GUARD')]))->toBe(['Proyek Beta'])
            ->and($titles(['on' => O::today()]))->toBe(['Proyek Alfa'])
            ->and($titles(['search' => 'beta']))->toBe(['Proyek Beta'])
            ->and($titles([], O::user(['PRO.view'], [['project', $a->id]])))->toBe(['Proyek Alfa']);
        $this->actingAs($viewer)->get(route('pro.index', ['search' => 'tidak-ada']))->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs($viewer)->get(route('pro.index'))->assertDontSee(__('pro::pro.ui.add'));
    });

    it('shows the approved manpower need per project, and says so when there is none', function () {
        $project = F::active(null, ['name' => 'Proyek Berkuota']);
        F::active(null, ['name' => 'Proyek Tanpa Kuota']);
        F::quota($project, F::position(), 6);

        $this->actingAs(O::user(['PRO.view']))->get(route('pro.index'))->assertSee('Jabatan GUARD 6')->assertSee(__('pro::pro.ui.needs_none'));
    });

    it('shows the empty state, and offers the create form only to company-scope managers with an active client', function () {
        $this->actingAs(F::manager())->get(route('pro.index'))->assertOk()->assertSee(__('pro::pro.ui.empty_title'))->assertSee(__('pro::pro.ui.need_client'));
        F::client();
        $this->actingAs(F::manager())->get(route('pro.index'))->assertSee(__('pro::pro.ui.save_draft'))->assertSee('Cleaning Service');
        $this->actingAs(F::manager([['project', 5]]))->get(route('pro.index'))->assertDontSee(__('pro::pro.ui.add'));
    });
});

describe('workflow through the pages', function () {
    it('creates, submits, and activates through the approvals page', function () {
        $client = F::client();
        $manager = F::manager();
        $pic = O::user([]);

        $this->actingAs($manager)->post(route('pro.store'), ['code' => 'ui-1', 'name' => 'Proyek Halaman', 'client_id' => $client->id, 'service_type_id' => F::service(), 'start_date' => O::today(), 'end_date' => O::today(90), 'pic_email' => $pic->email, 'key' => 'k1'])
            ->assertSessionHas('feedback.type', 'success');
        $project = Project::sole();
        expect($project->pic_user_id)->toBe($pic->id);
        $this->actingAs($manager)->get(route('pro.show', $project))->assertOk()->assertSee(__('pro::pro.ui.submit'))->assertSee('Rina PIC');
        $this->actingAs($manager)->post(route('pro.submit', $project), ['key' => 'k2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($manager)->get(route('pro.show', $project))->assertSee(__('pro::pro.ui.awaiting'))->assertDontSee(__('pro::pro.ui.edit'));
        $this->actingAs(F::reviewer())->get(route('approvals.index'))->assertSee('Proyek Halaman')->assertSee(__('apr::apr.types.pro.project'));

        approveLatest($this, 'pro.project');
        expect($project->fresh()->status)->toBe('active');
        $this->actingAs($manager)->get(route('pro.show', [$project, 'tab' => 'history']))->assertSee(__('pro::pro.status.active'));
    });

    it('shows validation errors inline and keeps nothing', function () {
        $client = F::client();

        $this->actingAs(F::manager())->post(route('pro.store'), ['code' => 'ui-2', 'name' => 'X', 'client_id' => $client->id, 'service_type_id' => F::service(), 'start_date' => O::today(10), 'end_date' => O::today(), 'key' => 'k1'])->assertSessionHasErrors('end_date');
        $this->actingAs(F::manager())->post(route('pro.store'), ['code' => 'ui-3', 'name' => 'X', 'client_id' => $client->id, 'service_type_id' => F::service(), 'start_date' => O::today(), 'end_date' => O::today(5), 'pic_email' => 'tidak-ada@example.test', 'key' => 'k2'])->assertSessionHasErrors('pic_email');
        expect(Project::count())->toBe(0);
    });

    it('adds a quota, submits it, and shows it once approved', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $position = F::position();

        $this->actingAs($manager)->get(route('pro.show', [$project, 'tab' => 'quotas']))->assertOk()->assertSee(__('pro::pro.ui.quota_none_title'))->assertSee(__('pro::pro.ui.quota_add'));
        $this->actingAs($manager)->post(route('pro.quotas.store', $project), ['version' => V::of($project->quotas()->get())] + ['position_id' => $position, 'quota' => 12, 'effective_from' => O::today(), 'key' => 'q1'])->assertSessionHas('feedback.type', 'success');
        $quota = ProjectQuota::sole();
        $this->actingAs($manager)->post(route('pro.quotas.submit', [$project, $quota]), ['key' => 'q2'])->assertSessionHas('feedback.type', 'success');
        approveLatest($this, 'pro.quota');

        $this->actingAs($manager)->get(route('pro.show', [$project, 'tab' => 'quotas']))->assertSee('Jabatan GUARD')->assertSee('12')->assertDontSee(__('pro::pro.ui.quota_none_title'));
        $this->actingAs($manager)->post(route('pro.quotas.store', $project), ['version' => V::of($project->quotas()->get())] + ['position_id' => $position, 'quota' => -2, 'effective_from' => O::today(3), 'key' => 'q3'])->assertSessionHasErrors('quota');
    });

    it('says sites are not available without the Site module, and links them once it exists', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $real = app(ProjectIntegrations::class)->siteDirectory();
        app()->instance(ProjectIntegrations::class, $absent = new ProjectIntegrations);

        $this->actingAs($manager)->get(route('pro.show', [$project, 'tab' => 'sites']))->assertOk()->assertSee(__('pro::pro.ui.sites_unavailable'))->assertDontSee(__('pro::pro.ui.link_site'));

        $absent->registerSiteDirectory($real); // objek yang sama: controller sudah memegangnya
        F::sites([1 => ['name' => 'Gedung Utama']]);
        $this->actingAs($manager)->get(route('pro.show', [$project, 'tab' => 'sites']))->assertSee(__('pro::pro.ui.link_site'))->assertSee('Gedung Utama');
        $this->actingAs($manager)->post(route('pro.sites.link', $project), ['site_id' => 1, 'key' => 's1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($manager)->post(route('pro.sites.unlink', [$project, 1]), ['key' => 's2'])->assertSessionHas('feedback.type', 'success');
        expect(ProjectSite::sole()->is_active)->toBeFalse();
    });

    it('closes through the pages, showing unavailable data and blockers', function () {
        $manager = F::manager();
        $project = F::active($manager);

        $this->actingAs($manager)->get(route('pro.show', $project))->assertSee(__('pro::pro.ui.blockers_title'))->assertSee(__('pro::pro.ui.not_available'));
        $this->actingAs($manager)->post(route('pro.closing', $project), ['key' => 'c0'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('pro.closing', $project), ['reason' => 'Kontrak selesai', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($manager)->get(route('pro.show', $project))->assertSee('acknowledge', false)->assertSee(__('pro::pro.ui.close_title'));
        $this->actingAs($manager)->post(route('pro.close', $project), ['reason' => 'Selesai', 'key' => 'c2'])->assertSessionHasErrors('project'); // tanpa pengakuan
        $this->actingAs($manager)->post(route('pro.close', $project), ['reason' => 'Selesai', 'acknowledge' => '1', 'key' => 'c3'])->assertSessionHas('feedback.type', 'success');
        expect($project->fresh()->status)->toBe('closed');
    });

    it('hides the close button while something blocks the closure', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $project->update(['status' => 'closing']);
        app(ProjectIntegrations::class)->registerBlockers('assignments', fn () => [['label' => 'Penempatan Budi']]);

        $this->actingAs($manager)->get(route('pro.show', $project))->assertSee('Penempatan Budi')->assertSee(__('pro::pro.ui.close_blocked'))->assertDontSee(__('pro::pro.ui.close_title'));
    });
});

describe('client pages', function () {
    it('shows the project on the client summary with a link between the two sections', function () {
        $client = F::client(['name' => 'PT Ringkas']);
        F::active(null, ['client_id' => $client->id, 'name' => 'Proyek Ringkasan']);
        $user = O::user(['CLI.view', 'PRO.view']);

        $this->actingAs($user)->get(route('cli.show', [$client, 'tab' => 'summary']))->assertOk()->assertSee('Proyek Ringkasan')->assertSee(route('pro.index'), false);
        $this->actingAs($user)->get(route('pro.index'))->assertSee(route('cli.index'), false);
    });
});
