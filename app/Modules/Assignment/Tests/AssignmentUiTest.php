<?php

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as F;
use Tests\Support\EmployeeFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;
use Tests\Support\Version as V;

/*
| UI-ASN-01 (`/placements`, portal Management): daftar + filter, tempatkan (cari nomor, periksa konflik, simpan), mutasi, tanggal selesai, batal,
| dan tab Penempatan pada detail karyawan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return list<string> nama karyawan pada kartu daftar */
function placementTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);

    return array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);
}

/** @return array<string, mixed> */
function placementForm(array $slot, array $extra = []): array
{
    return $extra + ['slot' => $slot['project']->id.':'.$slot['site']->id, 'position_id' => $slot['position'], 'location_mode' => 'site',
        'start_date' => F::day(), 'end_date' => F::day(90), 'key' => 'f-'.uniqid()];
}

describe('directory', function () {
    it('filters by start and end date, within scope (UI-ASN-01)', function () {
        $slot = F::slot();
        F::place(F::employee(['full_name' => 'Andi Satu']), $slot, ['start_date' => F::day(), 'end_date' => F::day(30)]);
        F::place(F::employee(['full_name' => 'Budi Dua']), $slot, ['start_date' => F::day(10), 'end_date' => F::day(60)]);
        F::place(F::employee(['full_name' => 'Citra Tiga']), $slot, ['start_date' => F::day(20), 'end_date' => F::day(90)]);
        $viewer = F::viewer();
        $titles = function (array $query, $user = null) use ($viewer) {
            $found = placementTitles($this->actingAs($user ?? $viewer)->get(route('asn.index', $query)));
            sort($found);

            return $found;
        };
        $titles = $titles->bindTo($this);
        $all = ['Andi Satu', 'Budi Dua', 'Citra Tiga'];

        expect($titles(['start_from' => F::day(10)]))->toBe(['Budi Dua', 'Citra Tiga'])
            ->and($titles(['end_to' => F::day(60)]))->toBe(['Andi Satu', 'Budi Dua'])
            ->and($titles(['start_from' => F::day(10), 'end_to' => F::day(60)]))->toBe(['Budi Dua'])
            ->and($titles(['start_from' => 'bukan-tanggal', 'end_to' => '2026-02-31']))->toBe($all)
            ->and($titles(['start_from' => ['x']]))->toBe($all)
            ->and($titles(['start_from' => F::day()], F::viewer([['project', 999999]])))->toBe([]);

        $this->actingAs($viewer)->get(route('asn.index', ['start_from' => F::day(500)]))->assertSee(__('common.ui.empty_no_results_title'))
            ->assertSee(__('common.ui.reset_filters'))->assertSee(__('asn::asn.ui.start_from'))->assertSee('value="'.F::day(500).'"', false);
        $this->actingAs($viewer)->get(route('asn.index', ['end_to' => F::day(-500)]))->assertSee(__('common.ui.reset_filters'))
            ->assertSee(__('asn::asn.ui.end_to'))->assertSee('value="'.F::day(-500).'"', false);
    });

    it('lists by scope with filters, and tells empty apart from no results', function () {
        $a = F::slot(['name' => 'Proyek Alfa']);
        $b = F::slot(['name' => 'Proyek Beta']);
        $one = F::employee(['full_name' => 'Andi Satu']);
        F::place($one, $a);
        F::place(F::employee(['full_name' => 'Budi Dua']), $b, ['start_date' => F::day(10)]);
        $viewer = F::viewer();
        $titles = function (array $query = [], $user = null) use ($viewer) {
            $found = placementTitles($this->actingAs($user ?? $viewer)->get(route('asn.index', $query)));
            sort($found);

            return $found;
        };
        $titles = $titles->bindTo($this);

        expect($titles())->toBe(['Andi Satu', 'Budi Dua'])
            ->and($titles(['status' => 'planned']))->toBe(['Budi Dua'])
            ->and($titles(['project' => $a['project']->id]))->toBe(['Andi Satu'])
            ->and($titles(['client' => $b['project']->client_id]))->toBe(['Budi Dua'])
            ->and($titles(['site' => $b['site']->id]))->toBe(['Budi Dua'])
            ->and($titles(['position' => $a['position']]))->toBe(['Andi Satu'])
            ->and($titles(['on' => F::day()]))->toBe(['Andi Satu'])
            ->and($titles(['search' => $one->employee_number]))->toBe(['Andi Satu'])
            ->and($titles([], F::viewer([['project', $b['project']->id]])))->toBe(['Budi Dua']);

        $this->actingAs($viewer)->get(route('asn.index', ['search' => 'tidak-ada']))->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs(F::viewer([['project', 999999]]))->get(route('asn.index'))->assertSee(__('asn::asn.ui.empty_title'))->assertDontSee('Proyek Alfa');
        $this->actingAs($viewer)->get(route('asn.index'))->assertDontSee(__('asn::asn.ui.add'));
        $this->actingAs(F::manager())->get(route('asn.index'))->assertSee(__('asn::asn.ui.add'));
    });
});

describe('placing', function () {
    it('looks the employee up by number, shows only name and number, checks conflicts, then saves', function () {
        $manager = F::manager();
        $slot = F::slot(['name' => 'Proyek Tujuan'], ['name' => 'Gedung Tujuan']);
        $employee = F::employee(['full_name' => 'Citra Tiga', 'phone' => '081234567890']);
        $create = fn (array $query = []) => $this->actingAs($manager)->get(route('asn.create', $query))->assertOk();

        $create()->assertSee(__('asn::asn.ui.lookup'))->assertDontSee(__('asn::asn.ui.save'));
        $create(['number' => 'EMP-999999'])->assertSee(__('asn::asn.errors.lookup'));
        $create(['number' => $employee->employee_number])->assertSee('Citra Tiga')->assertSee($employee->employee_number)->assertSee('Proyek Tujuan — Gedung Tujuan')
            ->assertSee(__('asn::asn.ui.check'))->assertSee(__('asn::asn.ui.save'))->assertDontSee('081234567890')->assertDontSee($employee->nik_masked);

        $form = placementForm($slot, ['employee_number' => $employee->employee_number]);
        $this->actingAs($manager)->post(route('asn.check'), $form)->assertOk()->assertSee(__('asn::asn.ui.no_conflict'));
        expect(Assignment::count())->toBe(0);

        $this->actingAs($manager)->post(route('asn.store'), $form)->assertSessionHas('feedback.type', 'success')->assertRedirect(route('asn.show', Assignment::sole()));
        $this->actingAs($manager)->post(route('asn.check'), placementForm($slot, ['employee_number' => $employee->employee_number]))->assertOk()->assertSee(__('asn::asn.ui.conflicts'))->assertSee('Proyek Tujuan');
        $this->actingAs($manager)->post(route('asn.store'), placementForm($slot, ['employee_number' => $employee->employee_number]))->assertSessionHasErrors('start_date');
        expect(Assignment::count())->toBe(1)->and(AuditLog::where('action', 'assignment.employee.looked_up')->count())->toBeGreaterThan(3);
    });

    it('offers only the destinations inside the manager scope', function () {
        $mine = F::slot(['name' => 'Proyek Saya']);
        F::slot(['name' => 'Proyek Orang']);
        $employee = F::employee();

        $this->actingAs(F::manager([['project', $mine['project']->id]]))->get(route('asn.create', ['number' => $employee->employee_number]))
            ->assertSee('Proyek Saya')->assertDontSee('Proyek Orang');
        $this->actingAs(F::manager([['project', 999999]]))->get(route('asn.create', ['number' => $employee->employee_number]))->assertSee(__('asn::asn.ui.no_slot'));
    });

    it('rejects an unknown supervisor email and a malformed destination', function () {
        $manager = F::manager();
        $slot = F::slot();
        $number = F::employee()->employee_number;

        $this->actingAs($manager)->post(route('asn.store'), placementForm($slot, ['employee_number' => $number, 'supervisor_email' => 'siapa@example.test']))->assertSessionHasErrors('supervisor_email');
        $this->actingAs($manager)->post(route('asn.store'), placementForm($slot, ['employee_number' => $number, 'slot' => 'bukan']))->assertSessionHasErrors('slot');
        // Galat kembali ke formulir (bukan ke URL /check yang hanya menerima POST).
        foreach (['asn.store', 'asn.check'] as $route) {
            $this->actingAs($manager)->from(route('asn.check'))->post(route($route), placementForm($slot, ['employee_number' => $number, 'end_date' => '']))
                ->assertRedirect(route('asn.create', ['number' => $number]))->assertSessionHasErrors('end_date');
        }
        expect(Assignment::count())->toBe(0);
    });
});

describe('changing', function () {
    it('transfers through the pages and shows both sides of the history', function () {
        $manager = F::manager();
        $from = F::slot(['name' => 'Proyek Asal']);
        $to = F::slot(['name' => 'Proyek Baru']);
        $old = F::place(F::employee(['full_name' => 'Dewi Empat']), $from);

        $this->actingAs($manager)->get(route('asn.show', $old))->assertOk()->assertSee('Dewi Empat')->assertSee(__('asn::asn.ui.mutate'))->assertSee(__('asn::asn.ui.change_end'))->assertDontSee(__('asn::asn.ui.cancel'));
        $this->actingAs($manager)->get(route('asn.mutate.form', $old))->assertOk()->assertSee(__('asn::asn.ui.effective_date'))->assertSee('Proyek Baru');

        $form = placementForm($to, ['start_date' => F::day(30), 'reason' => 'Rotasi']);
        $this->actingAs($manager)->post(route('asn.mutate.check', $old), $form)->assertOk()->assertSee(__('asn::asn.ui.no_conflict'));
        $this->actingAs($manager)->post(route('asn.mutate', $old), ['version' => V::of($old)] + ['reason' => '', 'key' => 'k0'] + $form)->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('asn.mutate', $old), ['version' => V::of($old)] + $form)->assertSessionHas('feedback.type', 'success');

        $new = Assignment::query()->where('previous_assignment_id', $old->id)->sole();
        $this->actingAs($manager)->get(route('asn.show', $old))->assertSee(route('asn.show', $new), false)->assertSee(__('asn::asn.kind.mutated'))->assertSee('Rotasi');
        $this->actingAs($manager)->get(route('asn.show', $new))->assertSee(route('asn.show', $old), false)->assertSee(__('asn::asn.ui.cancel'));

        $this->actingAs($manager)->post(route('asn.cancel', $new), ['reason' => 'Batal rotasi', 'key' => 'c1'])->assertSessionHas('feedback.message', __('asn::asn.ui.cancelled_restored_ok'));
        expect($old->fresh()->end_date->toDateString())->toBe(F::day(90));
    });

    it('changes the end date and hides actions once the placement is over', function () {
        $manager = F::manager();
        $row = F::place();

        $this->actingAs($manager)->post(route('asn.end', $row), ['version' => V::of($row)] + ['end_date' => F::day(45), 'reason' => '', 'key' => 'e0'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('asn.end', $row), ['version' => V::of($row)] + ['end_date' => F::day(45), 'reason' => 'Kontrak diperpendek', 'key' => 'e1'])->assertSessionHas('feedback.type', 'success');
        Carbon::setTestNow('2027-02-01 03:00:00');
        $this->actingAs($manager)->get(route('asn.show', $row))->assertSee(__('asn::asn.status.ended'))->assertDontSee(__('asn::asn.ui.change_end'))->assertDontSee(__('asn::asn.ui.mutate'));
    });

    it('lets the date field go back only as far as the backdating parameter allows', function () {
        $manager = F::manager();
        $row = F::place();
        Carbon::setTestNow('2026-11-20 03:00:00');

        $this->actingAs($manager)->get(route('asn.show', $row))->assertSee('min="2026-11-19"', false);
        SystemParameter::create(['key' => 'asn.backdate_max_days', 'version' => 1, 'value' => 7, 'effective_from' => '2026-01-01', 'status' => 'approved']);
        $this->actingAs($manager)->get(route('asn.show', $row))->assertSee('min="2026-11-12"', false);
    });

    it('shows no actions to a viewer, and no names of linked placements outside their access', function () {
        $from = F::slot(['name' => 'Proyek Asal']);
        $to = F::slot(['name' => 'Proyek Tertutup Rapat']);
        $old = F::place(null, $from);
        $this->actingAs(F::manager())->post(route('asn.mutate', $old), ['version' => V::of($old)] + placementForm($to, ['start_date' => F::day(30), 'reason' => 'Rotasi']));

        $viewer = F::viewer([['project', $from['project']->id]]);
        $this->actingAs($viewer)->get(route('asn.show', $old))->assertOk()->assertSee(__('asn::asn.ui.linked_hidden'))->assertDontSee('Proyek Tertutup Rapat')
            ->assertDontSee(__('asn::asn.ui.mutate'))->assertDontSee(__('asn::asn.ui.change_end'));
    });
});

describe('employee page', function () {
    it('has a placements tab with history by date, limited to the viewer access', function () {
        $employee = F::employee();
        F::place($employee, F::slot(['name' => 'Proyek Pertama']), ['end_date' => F::day(10)]);
        F::place($employee, F::slot(['name' => 'Proyek Kedua']), ['start_date' => F::day(11)]);
        $user = EmployeeFixtures::hr();
        Rbac::grant($user, Rbac::role('asn-view-'.$user->id, ['ASN.view']));
        $page = fn (array $query = []) => $this->actingAs($user)->get(route('emp.show', [$employee, 'tab' => 'placements'] + $query))->assertOk();

        $this->actingAs($user)->get(route('emp.show', $employee))->assertSee(__('asn::asn.ui.tab'));
        $page()->assertSee('Proyek Pertama')->assertSee('Proyek Kedua');
        // Panel tampil sebagai HTML, bukan teks markup.
        $page()->assertSee('<input type="hidden" name="tab" value="placements">', false)->assertDontSee('&lt;div', false);
        $page(['on' => F::day(20)])->assertSee('Proyek Kedua')->assertDontSee('Proyek Pertama');
        $page(['on' => '2020-01-01'])->assertSee(__('common.ui.empty_no_results_title'));

        $hr = EmployeeFixtures::hr();
        $this->actingAs($hr)->get(route('emp.show', $employee))->assertDontSee(__('asn::asn.ui.tab'));
        $this->actingAs($hr)->get(route('emp.show', [$employee, 'tab' => 'placements']))->assertOk()->assertDontSee('Proyek Pertama');
    });
});

describe('navigation and language', function () {
    it('shows the placements tab only with permission', function () {
        $user = O::user(['ASN.view', 'PRO.view']);

        $this->actingAs($user)->get(route('pro.index'))->assertSee(route('asn.index'), false)->assertSee(__('common.clients.placements'));
        $this->actingAs(O::user(['PRO.view']))->get(route('pro.index'))->assertDontSee(route('asn.index'), false);
    });

    it('renders in English', function () {
        $row = F::place();
        $viewer = F::viewer();
        $viewer->forceFill(['locale' => 'en'])->save();

        $this->actingAs($viewer)->get(route('asn.show', $row))->assertOk()->assertSee('Current')->assertSee('Placement created');
    });
});
