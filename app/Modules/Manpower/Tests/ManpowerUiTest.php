<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Version as V;

/*
| UI-MAN-01 (`/manpower`, portal Management): pemenuhan, daftar permintaan, ajukan, approve (menu Persetujuan), tautkan, penggantian, tutup.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function manForm(array $slot, array $extra = []): array
{
    return $extra + ['slot' => $slot['project']->id.':'.$slot['site']->id, 'position_id' => $slot['position'], 'quantity' => 2, 'target_date' => A::day(7), 'reason' => 'Tambah tenaga', 'key' => 'u-'.uniqid()];
}

describe('fulfillment', function () {
    it('shows quota, filled, shortage, and percentage, with N/A and unavailable instead of zero', function () {
        $half = F::slot(4, project: ['name' => 'Proyek Setengah'], site: ['name' => 'Site Setengah']);
        F::fill($half, 2);
        $zero = F::slot(0, project: ['name' => 'Proyek Nol']);
        $none = F::slot(null, project: ['name' => 'Proyek Tanpa Kuota']);
        F::fill($none, 1);
        $viewer = F::viewer();
        $page = fn (array $query = [], $user = null) => $this->actingAs($user ?? $viewer)->get(route('man.index', $query))->assertOk();

        $page()->assertSee('Proyek Setengah')->assertSee('50%')->assertSee('Proyek Nol')->assertSee(__('man::man.ui.na'))->assertSee('Proyek Tanpa Kuota')->assertSee(__('man::man.ui.no_quota'));
        // Nama proyek tetap ada di pilihan filter, jadi yang diperiksa adalah judul kartu.
        $page(['project' => $half['project']->id])->assertSee('Proyek Setengah')->assertSee('50%')->assertDontSee(__('man::man.ui.no_quota'));
        $page(['position' => $zero['position']])->assertSee(__('man::man.ui.na'))->assertDontSee('50%');
        $page(['on' => '2020-01-01'])->assertSee(__('common.ui.empty_no_results_title'));
        $page([], F::viewer([['project', 999999]]))->assertSee(__('man::man.ui.fulfillment_empty_title'))->assertDontSee('Proyek Setengah');
    });

    it('limits a site scope to its own site lines', function () {
        $wide = F::slot(5, perSite: false, project: ['name' => 'Proyek Lebar']);
        $mine = F::slot(3, project: ['name' => 'Proyek Site'], site: ['name' => 'Site Saya']);

        $this->actingAs(F::viewer([['site', $mine['site']->id]]))->get(route('man.index'))->assertSee('Site Saya')->assertDontSee('Proyek Lebar');
        $this->actingAs(F::viewer([['project', $wide['project']->id]]))->get(route('man.index'))->assertSee('Proyek Lebar')->assertSee(__('man::man.ui.all_sites'))->assertDontSee('Site Saya');
    });
});

describe('requests', function () {
    it('goes from a draft to approval to approved through the pages', function () {
        $creator = F::submitter();
        $slot = F::slot(10, project: ['name' => 'Proyek Alur'], site: ['name' => 'Site Alur']);

        $this->actingAs($creator)->get(route('man.create'))->assertOk()->assertSee('Proyek Alur — Site Alur')->assertSee(__('man::man.ui.save_draft'))->assertDontSee(__('man::man.ui.overfill_reason'));
        $this->actingAs($creator)->post(route('man.store'), manForm($slot, ['quantity' => 99]))->assertSessionHasErrors('quantity');
        $this->actingAs($creator)->post(route('man.store'), manForm($slot))->assertSessionHas('feedback.type', 'success');
        $request = ManpowerRequest::sole();

        $this->actingAs($creator)->get(route('man.show', $request))->assertOk()->assertSee($request->number())->assertSee(__('man::man.ui.submit'))->assertSee(__('man::man.ui.edit'));
        $this->actingAs(F::manager())->get(route('man.show', $request))->assertDontSee(__('man::man.ui.submit'));
        $this->actingAs($creator)->post(route('man.update', $request), ['version' => V::of($request)] + manForm($slot, ['quantity' => 3]))->assertSessionHas('feedback.type', 'success');
        $this->actingAs($creator)->post(route('man.submit', $request), ['key' => 's1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($creator)->get(route('man.show', $request))->assertSee(__('man::man.ui.awaiting'))->assertDontSee(__('man::man.ui.edit'));

        $approval = ApprovalRequest::query()->where('transaction_type', 'man.request')->sole();
        $reviewer = F::reviewer();
        $this->actingAs($reviewer)->get(route('approvals.show', $approval->public_id))->assertSee('Permintaan tenaga');
        $this->actingAs($reviewer)->post(route('approvals.decide', $approval->public_id), ['decision' => 'approve', 'key' => 'ap1', 'version' => $approval->lock_version])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($creator)->get(route('man.show', $request))->assertSee(__('man::man.status.approved'));
    });

    it('lists requests by scope with a status filter', function () {
        $a = F::slot(10, project: ['name' => 'Proyek Alfa']);
        $b = F::slot(10, project: ['name' => 'Proyek Beta']);
        $approved = F::approved($a);
        $draft = F::draft($b);
        $viewer = F::viewer();
        $page = fn (array $query = [], $user = null) => $this->actingAs($user ?? $viewer)->get(route('man.index', ['tab' => 'requests'] + $query))->assertOk();

        $page()->assertSee($approved->number())->assertSee($draft->number())->assertDontSee(__('man::man.ui.add'));
        $page(['status' => 'draft'])->assertSee($draft->number())->assertDontSee($approved->number());
        $page(['project' => $a['project']->id])->assertSee($approved->number())->assertDontSee($draft->number());
        $page([], F::viewer([['project', $b['project']->id]]))->assertSee($draft->number())->assertDontSee($approved->number());
        $page(['status' => 'rejected'])->assertSee(__('common.ui.empty_no_results_title'));
        $this->actingAs(F::submitter())->get(route('man.index', ['tab' => 'requests']))->assertSee(__('man::man.ui.add'));
    });

    it('offers the overfill reason only to a reviewer', function () {
        F::slot(1);

        $this->actingAs(F::reviewer())->get(route('man.create'))->assertSee(__('man::man.ui.overfill_reason'));
        $this->actingAs(F::manager())->get(route('man.create'))->assertDontSee(__('man::man.ui.overfill_reason'));
        $this->actingAs(O::user(['ASN.view', 'ASN.manage', 'MAN.review']))->get(route('asn.create', ['number' => A::employee()->employee_number]))->assertSee(__('asn::asn.ui.overfill_reason'));
        $this->actingAs(A::manager())->get(route('asn.create', ['number' => A::employee()->employee_number]))->assertDontSee(__('asn::asn.ui.overfill_reason'));
    });

    it('links a placement, flags a departure, creates a replacement, and closes the request', function () {
        $manager = F::manager();
        $slot = F::slot(1);
        $request = F::approved($slot, ['quantity' => 1, 'target_date' => A::day()]);
        $employee = A::employee(['full_name' => 'Eka Terisi']);
        $row = A::place($employee, $slot);
        $show = fn ($user = null) => $this->actingAs($user ?? $manager)->get(route('man.show', $request))->assertOk();

        $show()->assertSee(__('man::man.ui.candidates'))->assertSee('Eka Terisi');
        $this->actingAs($manager)->post(route('man.link', $request), ['assignment_id' => $row->id, 'key' => 'l1'])->assertSessionHas('feedback.type', 'success');
        $show()->assertSee(__('man::man.status.filled'))->assertSee(__('man::man.ui.unlink'));
        $show(F::viewer())->assertDontSee('Eka Terisi')->assertSee(__('man::man.ui.placement_hidden'))->assertDontSee(__('man::man.ui.unlink'))->assertDontSee(__('man::man.ui.close'));

        app(ChangeAssignmentEnd::class)->handle(A::manager(), $row, A::day(3), 'Resign', 'e1');
        Carbon::setTestNow('2026-11-10 03:00:00');
        $show()->assertSee(__('man::man.ui.needs_replacement'))->assertSee(__('man::man.status.approved'))->assertSee(__('man::man.ui.create_replacement'));
        $this->actingAs($manager)->post(route('man.replace', $request), ['assignment_id' => $row->id, 'target_date' => A::day(), 'reason' => '', 'key' => 'r0'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('man.replace', $request), ['assignment_id' => $row->id, 'target_date' => A::day(), 'reason' => 'Resign', 'key' => 'r1'])->assertSessionHas('feedback.type', 'success');

        $replacement = ManpowerRequest::query()->where('type', 'replacement')->sole();
        $show()->assertSee(route('man.show', $replacement), false)->assertDontSee(__('man::man.ui.needs_replacement'));
        $this->actingAs($manager)->get(route('man.show', $replacement))->assertSee(route('man.show', $request), false)->assertSee(__('man::man.type.replacement'));

        $this->actingAs($manager)->post(route('man.close', $request), ['reason' => '', 'key' => 'c0'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('man.close', $request), ['reason' => 'Selesai', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $show()->assertSee(__('man::man.status.closed'))->assertSee('Selesai')->assertDontSee(__('man::man.ui.candidates'));
    });

    it('removes a wrong link through the page', function () {
        $slot = F::slot(5);
        $request = F::approved($slot, ['target_date' => A::day()]);
        $row = F::fill($slot, 1)[0];
        $manager = F::manager();
        $this->actingAs($manager)->post(route('man.link', $request), ['assignment_id' => $row->id, 'key' => 'l1']);
        $link = ManpowerFill::sole();

        $this->actingAs($manager)->post(route('man.unlink', [$request, $link]), ['reason' => 'Salah tautan', 'key' => 'u1'])->assertSessionHas('feedback.type', 'success');
        expect($link->fresh()->unlinked_at)->not->toBeNull();
    });
});

describe('navigation and language', function () {
    it('shows the manpower tab only with permission, and renders in English', function () {
        $user = O::user(['MAN.view', 'PRO.view']);

        $this->actingAs($user)->get(route('pro.index'))->assertSee(route('man.index'), false)->assertSee(__('common.clients.manpower'));
        $this->actingAs(O::user(['PRO.view']))->get(route('pro.index'))->assertDontSee(route('man.index'), false);

        F::slot(2);
        $user->forceFill(['locale' => 'en'])->save();
        $this->actingAs($user)->get(route('man.index'))->assertSee('Shortage')->assertSee('Fulfillment');
    });
});
