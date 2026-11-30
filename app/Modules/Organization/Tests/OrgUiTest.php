<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Support\Time\BusinessDate;
use Tests\Support\OrgFixtures as F;
use Tests\Support\Version as V;

/*
| UI-ORG-01 (/people/organization): daftar dibatasi scope dengan filter, bagan per tanggal, form draf -> ajukan, tolak siklus,
| histori efektif, state kosong dan hasil filter kosong.
*/

beforeEach(fn () => F::boot());

function tomorrowStr(): string
{
    return BusinessDate::now()->addDay()->toDateString();
}

/** Judul kartu hasil (h2), terpisah dari pilihan filter. @return list<string> */
function unitTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);

    $titles = array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);

    return array_values(array_diff($titles, [__('org::org.ui.add_unit'), __('org::org.ui.add_position'), __('org::org.ui.add_supervisor')]));
}

describe('lists and chart', function () {
    it('lists units limited to my scope, with filters and an empty state', function () {
        $group = F::unit('GRP', null, ['name' => 'Facility', 'type' => 'service_group']);
        $a = F::unit('ALFA', $group->id, ['name' => 'Alfa Dept']);
        F::unit('BETA', null, ['name' => 'Beta Dept']);
        $company = F::hr();
        $scoped = F::hr([['unit', $a->id]]);

        expect(unitTitles($this->actingAs($company)->get(route('org.index'))))->toBe(['Alfa Dept', 'Beta Dept', 'Facility'])
            ->and(unitTitles($this->actingAs($scoped)->get(route('org.index'))))->toBe(['Alfa Dept'])
            ->and(unitTitles($this->actingAs($company)->get(route('org.index', ['type' => 'service_group']))))->toBe(['Facility'])
            ->and(unitTitles($this->actingAs($company)->get(route('org.index', ['search' => 'beta']))))->toBe(['Beta Dept']);
        $this->actingAs($scoped)->get(route('org.index'))->assertDontSee('Beta Dept'); // juga tidak muncul sebagai pilihan induk
        $this->actingAs($company)->get(route('org.index', ['search' => 'tidak-ada-sama-sekali']))->assertSee(__('common.ui.empty_no_results_title'));
    });

    it('shows an empty state before any unit exists', function () {
        $this->actingAs(F::hr())->get(route('org.index'))->assertOk()->assertSee(__('org::org.ui.empty_units_title'));
    });

    it('draws the chart for a chosen date, scoped, and not for dates before the structure existed', function () {
        $group = F::unit('GRP', null, ['name' => 'Kelompok Satu']);
        $kid = F::unit('KID', $group->id, ['name' => 'Anak Unit']);
        $viewer = F::hr();

        $this->actingAs($viewer)->get(route('org.index', ['tab' => 'chart']))->assertOk()->assertSee('Kelompok Satu')->assertSee('Anak Unit')->assertSee('aria-label="'.__('org::org.ui.tab_chart').'"', false)->assertSee('aria-expanded', false);
        $this->actingAs($viewer)->get(route('org.index', ['tab' => 'chart', 'on' => BusinessDate::now()->subYear()->toDateString()]))->assertSee(__('org::org.ui.empty_chart_title'));
        $this->actingAs(F::hr([['unit', $kid->id]]))->get(route('org.index', ['tab' => 'chart']))->assertSee('Anak Unit')->assertDontSee('Kelompok Satu');
    });

    it('lists positions and supervisors with their current state', function () {
        $unit = F::unit('POSU', null, ['name' => 'Unit Posisi']);
        F::position('MGR', $unit->id, ['name' => 'Manajer Operasional']);
        [$a, $b] = [User::factory()->create(['name' => 'Siti Bawahan']), User::factory()->create(['name' => 'Budi Atasan'])];
        F::supervise($a->id, $b->id);
        $viewer = F::hr();

        $this->actingAs($viewer)->get(route('org.index', ['tab' => 'positions']))->assertOk()->assertSee('Manajer Operasional')->assertSee('Unit Posisi');
        $this->actingAs($viewer)->get(route('org.index', ['tab' => 'supervisors']))->assertOk()->assertSee('Siti Bawahan')->assertSee('Budi Atasan');
        $this->actingAs($viewer)->get(route('org.index', ['tab' => 'supervisors', 'search' => 'nomatch']))->assertSee(__('common.ui.empty_no_results_title'));
    });
});

describe('forms', function () {
    it('creates a unit draft, shows it, and submits it for approval from the detail page', function () {
        $hr = F::hr();

        $this->actingAs($hr)->post(route('org.units.store'), ['code' => 'ops', 'type' => 'department', 'name' => 'Operations', 'effective_from' => tomorrowStr(), 'key' => 'u1'])
            ->assertSessionHas('feedback.type', 'success');
        $unit = OrgUnit::sole();
        $this->actingAs($hr)->get(route('org.units.show', $unit))->assertOk()->assertSee('Operations')->assertSee(__('org::org.ui.submit'));

        $version = OrgUnitVersion::sole();
        $this->actingAs($hr)->post(route('org.submit', ['unit', $version->id]), ['key' => 's1'])->assertSessionHas('feedback.type', 'success');
        expect($version->fresh()->status)->toBe('in_review');
        $this->actingAs($hr)->get(route('org.units.show', $unit))->assertSee(__('org::org.ui.awaiting'))->assertDontSee(__('org::org.ui.submit'));
    });

    it('shows validation errors inline and keeps nothing', function () {
        $hr = F::hr();

        $this->actingAs($hr)->post(route('org.units.store'), ['code' => 'a b', 'type' => 'department', 'name' => 'X', 'effective_from' => tomorrowStr(), 'key' => 'u1'])->assertSessionHasErrors('code');
        $this->actingAs($hr)->post(route('org.units.store'), ['code' => 'GOOD', 'type' => 'department', 'name' => 'X', 'effective_from' => '2020-01-01', 'key' => 'u2'])->assertSessionHasErrors('change');
        expect(OrgUnit::count())->toBe(0);
    });

    it('rejects a hierarchy cycle through the page with the explanation', function () {
        $a = F::unit('CYA');
        $b = F::unit('CYB', $a->id);

        $response = $this->actingAs(F::hr())->post(route('org.units.update', $a), ['version' => V::of(OrgUnitVersion::query()->where('unit_id', $a->id)->get())] + ['name' => 'Cya', 'parent_unit_id' => $b->id, 'is_active' => '1', 'effective_from' => tomorrowStr(), 'key' => 'c1']);

        $response->assertSessionHasErrors('change');
        expect(session('errors')->first('change'))->toBe(__('org::org.errors.unit_cycle'))->and(OrgUnitVersion::where('unit_id', $a->id)->count())->toBe(1);
    });

    it('UAT: supervisor cycle through the page is rejected', function () {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        F::supervise($b->id, $a->id); // A atasan B
        $hr = F::hr();

        $this->actingAs($hr)->post(route('org.supervisors.store'), ['version' => V::of(OrgSupervisorLink::openChanges())] + ['subject_email' => $a->email, 'supervisor_email' => $b->email, 'effective_from' => tomorrowStr(), 'key' => 'sv1'])->assertSessionHasErrors('change');
        $this->actingAs($hr)->post(route('org.supervisors.store'), ['version' => V::of(OrgSupervisorLink::openChanges())] + ['subject_email' => 'tidak-ada@example.test', 'effective_from' => tomorrowStr(), 'key' => 'sv2'])->assertSessionHasErrors('subject_email');
        expect(OrgSupervisorLink::where('subject_user_id', $a->id)->count())->toBe(0);
    });

    it('creates a position and a supervisor link as drafts through the pages', function () {
        $unit = F::unit('PU');
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $hr = F::hr();

        $this->actingAs($hr)->post(route('org.positions.store'), ['code' => 'STF', 'name' => 'Staff', 'unit_id' => $unit->id, 'level' => 2, 'effective_from' => tomorrowStr(), 'key' => 'p1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->post(route('org.supervisors.store'), ['version' => V::of(OrgSupervisorLink::openChanges())] + ['subject_email' => $a->email, 'supervisor_email' => $b->email, 'effective_from' => tomorrowStr(), 'key' => 'sv1'])->assertSessionHas('feedback.type', 'success');

        expect(OrgPositionVersion::sole()->status)->toBe('draft')->and(OrgSupervisorLink::sole()->status)->toBe('draft');
        $link = OrgSupervisorLink::sole();
        $this->actingAs($hr)->post(route('org.submit', ['supervisor', $link->id]), ['key' => 'sb1'])->assertSessionHas('feedback.type', 'success');
        expect($link->fresh()->status)->toBe('in_review');
    });

    it('hides write forms from a viewer without create/update', function () {
        F::unit('VW');
        $viewer = F::user(['ORG.view']);

        $this->actingAs($viewer)->get(route('org.index'))->assertOk()->assertDontSee(__('org::org.ui.add_unit'));
        $this->actingAs(F::hr())->get(route('org.index'))->assertSee(__('org::org.ui.add_unit'));
    });
});

describe('detail and history', function () {
    it('shows the effective history of a unit, with the old version kept', function () {
        $unit = F::unit('HST', null, ['name' => 'Lama']);
        $hr = F::hr();
        F::approve($hr, F::unitDraft($hr, ['name' => 'Baru', 'effective_from' => F::today(4)], $unit));

        $this->actingAs($hr)->get(route('org.units.show', $unit))->assertOk()->assertSee('Lama')->assertSee('Baru')->assertSee(__('org::org.ui.history'));
    });

    it('goes through the approvals page: the manager sees the task and approval makes it effective', function () {
        $hr = F::hr();
        $manager = F::manager();
        $draft = F::unitDraft($hr, ['code' => 'NEWD', 'name' => 'Departemen Baru', 'effective_from' => tomorrowStr()]);
        $this->actingAs($hr)->post(route('org.submit', ['unit', $draft->id]), ['key' => 's1']);

        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee('NEWD')->assertSee(__('apr::apr.types.org.unit'));
        $request = ApprovalRequest::sole();
        $this->actingAs($manager)->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'd1', 'version' => $request->lock_version])->assertSessionHas('feedback.type', 'success');

        expect($draft->fresh()->status)->toBe('active');
    });
});
