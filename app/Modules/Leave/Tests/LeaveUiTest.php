<?php

use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures as F;
use Tests\Support\Rbac;
use Tests\Support\ShiftFixtures as S;

/*
| UI-LEV-01 (`/leave`): portal Employee (saldo, ajukan, status, alasan penolakan) dan Management (permintaan, atas nama, kalender, saldo,
| jenis, rekap).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker(AssignmentFixtures::slot([], ['name' => 'Site Alfa']));
    $this->me['employee']->update(['full_name' => 'Andi Satu']);
    $this->type = F::type(['code' => 'TAHUNAN', 'name' => 'Cuti Tahunan']);
    F::balance($this->me, $this->type, 10);
});

afterEach(fn () => Carbon::setTestNow());

describe('employee portal', function () {
    it('shows balances, submits with a clear balance error, and shows the decision', function () {
        $user = $this->me['user'];
        $form = ['leave_type_id' => $this->type->id, 'start_date' => S::day(1), 'end_date' => S::day(2), 'reason' => 'Acara keluarga'];

        $this->actingAs($user)->get(route('lev.mine'))->assertOk()->assertSee('Cuti Tahunan')->assertSee(__('lev::lev.ui.available', ['days' => 10]))->assertSee('name="attachment"', false);
        $this->get(route('employee.home'))->assertOk();
        $this->actingAs($user)->from(route('lev.mine'))->post(route('lev.mine.store'), ['end_date' => S::day(30), 'key' => 'm0'] + $form)->assertSessionHasErrors('leave_type_id');
        $this->actingAs($user)->post(route('lev.mine.store'), $form + ['key' => 'm1'])->assertSessionHas('feedback.type', 'success')->assertRedirect(route('lev.mine'));
        $request = LeaveRequest::sole();
        $this->actingAs($user)->get(route('lev.mine'))->assertSee($request->number())->assertSee(__('lev::lev.status.in_review'))->assertSee(__('lev::lev.ui.available', ['days' => 8]))
            ->assertSee(__('lev::lev.ui.withdraw'));

        F::decide($request, 'reject');
        $this->actingAs($user)->get(route('lev.mine'))->assertSee(__('lev::lev.status.rejected'))->assertSee('Catatan keputusan')->assertSee(__('lev::lev.ui.available', ['days' => 10]));
    });

    it('edits a returned request and withdraws a pending one', function () {
        $request = F::request($this->me, $this->type, 1, 3);
        F::decide($request, 'return');
        $user = $this->me['user'];

        $html = $this->actingAs($user)->get(route('lev.mine.edit', $request))->assertOk()->assertSee('Keperluan keluarga')->getContent();
        preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $found);
        $this->actingAs($user)->post(route('lev.mine.update', $request), ['leave_type_id' => $this->type->id, 'start_date' => S::day(1), 'end_date' => S::day(1), 'reason' => 'Sehari saja', 'version' => $found[1], 'key' => 'e1'])
            ->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->days)->toBe(1);
        $this->actingAs($user)->post(route('lev.mine.cancel', $request), ['reason' => 'Tidak jadi', 'key' => 'w1'])->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->status())->toBe('cancelled');
    });

    it('explains empty and unlinked states, and shows only ones own requests', function () {
        F::request($this->me, $this->type);
        $other = F::worker();

        $this->actingAs($other['user'])->get(route('lev.mine'))->assertSee(__('lev::lev.ui.no_balance_title'))->assertDontSee('Andi Satu')->assertDontSee('Keperluan keluarga');
        $user = A::portalUser();
        Rbac::grant($user, Rbac::role('lv-'.$user->id, ['LEV.view', 'LEV.submit']), [['own']]);
        $this->actingAs($user)->get(route('lev.mine'))->assertSee(__('lev::lev.ui.unlinked_title'));
    });
});

describe('management', function () {
    beforeEach(function () {
        $this->other = F::worker(AssignmentFixtures::slot([], ['name' => 'Site Beta']));
        $this->other['employee']->update(['full_name' => 'Budi Dua']);
        F::balance($this->other, $this->type, 5);
        $this->sick = F::type(['code' => 'SAKIT', 'name' => 'Izin Sakit', 'uses_balance' => false, 'requires_attachment' => true]);
        $this->mine = F::request($this->me, $this->type, 1, 2);
        $this->theirs = F::request($this->other, $this->sick, 3, 3, ['attachment' => A::selfie('surat.jpg')]);
    });

    it('lists requests within scope with filters', function () {
        $list = fn (array $query = [], $user = null) => $this->actingAs($user ?? F::viewer())->get(route('lev.index', $query))->assertOk();

        $list()->assertSee('Andi Satu')->assertSee('Budi Dua')->assertSee($this->mine->number());
        $list(['type' => $this->sick->id])->assertSee('Budi Dua')->assertDontSee('Andi Satu');
        $list(['status' => 'approved'])->assertSee(__('common.ui.empty_no_results_title'));
        $list(['search' => 'Budi'])->assertDontSee('Andi Satu');
        $list([], F::viewer([['site', $this->me['placement']->site_id]]))->assertSee('Andi Satu')->assertDontSee('Budi Dua')->assertDontSee(route('lev.create'), false);
    });

    it('shows a request with its dates, balance, approval link, and audited attachment', function () {
        $viewer = F::viewer();
        $this->actingAs($viewer)->get(route('lev.show', $this->mine))->assertOk()->assertSee('Andi Satu')->assertSee('3 Nov 2026')->assertSee('4 Nov 2026')->assertSee(__('lev::lev.ui.available', ['days' => 8]));
        $this->actingAs($viewer)->get(route('lev.show', $this->theirs))->assertSee('signature=', false);
        $this->actingAs($viewer)->get(route('lev.attachment', $this->theirs))->assertForbidden();
        $this->actingAs($viewer)->get(URL::temporarySignedRoute('lev.attachment', now()->addMinutes(5), ['leave' => $this->theirs->id]))->assertOk();
        expect(AuditLog::where('action', 'leave.attachment.viewed')->sole()->critical)->toBeTrue();
    });

    it('reverses an approved leave from its page', function () {
        F::decide($this->mine);
        $boss = F::supervisor();

        $this->actingAs($boss)->get(route('lev.show', $this->mine))->assertSee(__('lev::lev.ui.reverse'));
        $this->actingAs($boss)->post(route('lev.cancel', $this->mine), ['reason' => 'Dipanggil bekerja', 'key' => 'rv1'])->assertSessionHas('feedback.type', 'success');
        expect($this->mine->fresh()->status())->toBe('cancelled');
        $this->actingAs(F::viewer())->get(route('lev.show', $this->mine))->assertDontSee(__('lev::lev.ui.reverse'))->assertSee('Dipanggil bekerja');
    });

    it('records leave on behalf of someone', function () {
        $hr = F::hr();
        $number = $this->me['employee']->employee_number;

        $this->actingAs($hr)->get(route('lev.create', ['number' => $number]))->assertOk()->assertSee('Andi Satu');
        $this->actingAs($hr)->get(route('lev.create', ['number' => 'EMP-999999']))->assertSee(__('lev::lev.errors.unknown_employee'));
        $this->actingAs($hr)->post(route('lev.store'), ['employee_id' => $this->me['employee']->id, 'leave_type_id' => $this->type->id, 'start_date' => S::day(8), 'end_date' => S::day(8), 'reason' => 'Dicatat HR', 'key' => 'h1'])
            ->assertSessionHas('feedback.type', 'success');
        expect(LeaveRequest::count())->toBe(3);
    });

    it('manages types and balances', function () {
        $hr = F::hr();
        $this->actingAs($hr)->post(route('lev.types.store'), ['code' => 'MELAHIRKAN', 'name' => 'Cuti Melahirkan', 'uses_balance' => 0, 'requires_attachment' => 1, 'is_paid' => 1, 'key' => 't1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->get(route('lev.types'))->assertOk()->assertSee('Cuti Melahirkan');
        $this->actingAs($hr)->post(route('lev.types.deactivate', LeaveType::where('code', 'MELAHIRKAN')->sole()), ['reason' => 'Tidak dipakai', 'key' => 't2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs(F::viewer())->get(route('lev.types'))->assertOk()->assertDontSee(__('lev::lev.ui.add_type'));

        $this->actingAs($hr)->post(route('lev.balances.grant'), ['employee_numbers' => $this->me['employee']->employee_number.', '.$this->other['employee']->employee_number, 'leave_type_id' => $this->type->id,
            'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'days' => 12, 'reason' => 'Periode baru', 'key' => 'g1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->post(route('lev.balances.grant'), ['employee_numbers' => 'EMP-999999', 'leave_type_id' => $this->type->id, 'period_start' => '2028-01-01', 'period_end' => '2028-12-31', 'days' => 1, 'reason' => 'x', 'key' => 'g2'])
            ->assertSessionHasErrors('employee_numbers');
        expect(LeaveBalance::count())->toBe(4);

        $balance = LeaveBalance::where('employee_id', $this->me['employee']->id)->orderBy('id')->first();
        $this->actingAs($hr)->get(route('lev.balances'))->assertOk()->assertSee('Andi Satu')->assertSee('name="version" value="'.RecordVersion::of($balance->entries()->get()).'"', false);
        $this->actingAs($hr)->post(route('lev.balances.adjust', $balance), ['days' => 2, 'reason' => 'Tambahan', 'version' => RecordVersion::of($balance->entries()->get()), 'key' => 'a1'])->assertSessionHas('feedback.type', 'success');
    });

    it('shows a month calendar and a summary of approved days', function () {
        F::decide($this->mine);
        $viewer = F::viewer();

        $this->actingAs($viewer)->get(route('lev.calendar', ['month' => '2026-11']))->assertOk()->assertSee('Andi Satu')->assertSee('Budi Dua')->assertSee(__('lev::lev.status.in_review'));
        $this->actingAs($viewer)->get(route('lev.calendar', ['month' => '2027-05']))->assertSee(__('lev::lev.ui.calendar_empty'));
        $this->actingAs($viewer)->get(route('lev.recap', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('Andi Satu')->assertSee('TAHUNAN')->assertDontSee('Budi Dua');
    });
});

it('renders in English', function () {
    $hr = F::hr();
    $hr->forceFill(['locale' => 'en'])->save();

    foreach (['lev.index', 'lev.create', 'lev.calendar', 'lev.balances', 'lev.types', 'lev.recap'] as $name) {
        $this->actingAs($hr)->get(route($name))->assertOk()->assertDontSee('lev::lev.', false);
    }
});
