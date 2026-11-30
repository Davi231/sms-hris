<?php

use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OvertimeFixtures as F;
use Tests\Support\Rbac;
use Tests\Support\ShiftFixtures as S;

/*
| UI-OVT-01 (`/overtime`): portal Employee (ajukan, status, catatan keputusan, realisasi) dan Management (permintaan, realisasi atas nama,
| verifikasi, pembatalan, ekspor payroll). Persetujuan rencana tetap lewat menu Persetujuan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker(AssignmentFixtures::slot([], ['name' => 'Site Alfa']));
    $this->me['employee']->update(['full_name' => 'Andi Satu']);
});

afterEach(fn () => Carbon::setTestNow());

describe('employee portal', function () {
    it('shows the empty state, submits with a clear date error, and shows the decision', function () {
        $user = $this->me['user'];
        $form = ['work_date' => S::day(0), 'start_time' => '16:00', 'end_time' => '18:00', 'reason' => 'Serah terima shift'];

        $this->actingAs($user)->get(route('ovt.mine'))->assertOk()->assertSee(__('ovt::ovt.ui.requests_empty'))->assertSee('name="work_date"', false)->assertSee(__('ovt::ovt.ui.pay_notice'));
        $this->actingAs($user)->from(route('ovt.mine'))->post(route('ovt.mine.store'), ['work_date' => S::day(-30), 'key' => 'm0'] + $form)->assertSessionHasErrors('work_date');
        $this->actingAs($user)->post(route('ovt.mine.store'), $form + ['key' => 'm1'])->assertSessionHas('feedback.type', 'success')->assertRedirect(route('ovt.mine'));
        $request = OvertimeRequest::sole();
        $this->actingAs($user)->get(route('ovt.mine'))->assertSee($request->number())->assertSee(__('ovt::ovt.status.in_review'))->assertSee(__('ovt::ovt.ui.minutes', ['count' => 120]))
            ->assertSee(__('ovt::ovt.ui.withdraw'))->assertDontSee(__('ovt::ovt.ui.record_actual'));

        F::decide($request, 'reject');
        $this->actingAs($user)->get(route('ovt.mine'))->assertSee(__('ovt::ovt.status.rejected'))->assertSee('Catatan keputusan');
    });

    it('edits a returned request and withdraws a pending one', function () {
        $request = F::request($this->me);
        F::decide($request, 'return');
        $user = $this->me['user'];

        $html = $this->actingAs($user)->get(route('ovt.mine.edit', $request))->assertOk()->assertSee('Serah terima')->assertSee('value="16:00"', false)->getContent();
        preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $found);
        $this->actingAs($user)->post(route('ovt.mine.update', $request), ['work_date' => S::day(0), 'start_time' => '16:00', 'end_time' => '17:00', 'reason' => 'Satu jam saja', 'version' => $found[1], 'key' => 'e1'])
            ->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->planned_minutes)->toBe(60);
        $this->actingAs($user)->post(route('ovt.mine.cancel', $request), ['reason' => 'Tidak jadi', 'key' => 'w1'])->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->status())->toBe('cancelled');
    });

    it('records actual hours from attendance without asking for manual times', function () {
        $request = F::approved($this->me);
        F::workday($this->me, '19:00');
        $user = $this->me['user'];

        $this->actingAs($user)->get(route('ovt.mine'))->assertSee(__('ovt::ovt.ui.record_actual'));
        $this->actingAs($user)->get(route('ovt.mine.realize.form', $request))->assertOk()->assertSee(__('ovt::ovt.ui.from_attendance', ['counted' => 120, 'excess' => 60]))->assertDontSee('name="start_time"', false);
        $this->actingAs($user)->post(route('ovt.mine.realize', $request), ['key' => 'r1'])->assertSessionHas('feedback.type', 'success')->assertRedirect(route('ovt.mine'));
        expect($request->fresh()->actual_source)->toBe('attendance');
        $this->actingAs($user)->get(route('ovt.mine'))->assertSee(__('ovt::ovt.status.realized'))->assertSee(__('ovt::ovt.ui.counted_line', ['counted' => 120, 'excess' => 60]));
    });

    it('asks for manual times and evidence on a day without attendance', function () {
        S::published($this->me['placement'], 0, null, ['kind' => 'off']);
        $request = F::approved($this->me, 0, '09:00', '12:00');
        Carbon::setTestNow('2026-11-02 08:00:00');
        $user = $this->me['user'];

        $this->actingAs($user)->get(route('ovt.mine.realize.form', $request))->assertOk()->assertSee('name="start_time"', false)->assertSee('name="evidence"', false)->assertSee('enctype="multipart/form-data"', false);
        $this->actingAs($user)->from(route('ovt.mine.realize.form', $request))->post(route('ovt.mine.realize', $request), ['start_time' => '09:00', 'end_time' => '12:00', 'key' => 'r2'])->assertSessionHasErrors('evidence');
        $this->actingAs($user)->post(route('ovt.mine.realize', $request), ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg'), 'key' => 'r3'])->assertSessionHas('feedback.type', 'success');
    });

    it('explains the unlinked state and shows only ones own requests', function () {
        F::request($this->me);
        $other = F::worker();

        $this->actingAs($other['user'])->get(route('ovt.mine'))->assertSee(__('ovt::ovt.ui.requests_empty'))->assertDontSee('Serah terima');
        $user = A::portalUser();
        Rbac::grant($user, Rbac::role('ov-'.$user->id, ['OVT.view', 'OVT.submit']), [['own']]);
        $this->actingAs($user)->get(route('ovt.mine'))->assertSee(__('ovt::ovt.ui.unlinked_title'));
    });

    it('switches between leave and overtime under Requests', function () {
        $this->actingAs($this->me['user'])->get(route('lev.mine'))->assertSee('href="'.route('ovt.mine').'"', false);
        $this->get(route('ovt.mine'))->assertSee('href="'.route('lev.mine').'"', false)->assertSee('aria-current="page"', false);
    });
});

describe('management portal', function () {
    it('lists requests with filters and distinguishes empty from no result', function () {
        $viewer = F::viewer();
        $this->actingAs($viewer)->get(route('ovt.index'))->assertOk()->assertSee(__('ovt::ovt.ui.empty_title'))->assertSee('href="'.route('ovt.index').'"', false);

        $request = F::request($this->me);
        $this->actingAs($viewer)->get(route('ovt.index'))->assertSee('Andi Satu')->assertSee($request->number())->assertSee('Site Alfa');
        $this->get(route('ovt.index', ['search' => 'andi', 'status' => 'in_review']))->assertSee('Andi Satu');
        $this->get(route('ovt.index', ['status' => 'verified']))->assertSee(__('common.ui.empty_no_results_title'))->assertDontSee('Andi Satu');
    });

    it('filters by date and tells requested from actual durations', function () {
        $old = F::approved($this->me, -1, '16:00', '17:00');
        $today = F::approved($this->me);
        F::workday($this->me, '19:00');
        F::realize($today, $this->me['user']);
        $viewer = F::viewer();

        $this->actingAs($viewer)->get(route('ovt.index', ['from' => S::day(0), 'to' => S::day(0)]))->assertSee($today->number())->assertDontSee($old->number())
            ->assertSee(__('ovt::ovt.ui.counted_line', ['counted' => 120, 'excess' => 60]));
        $this->get(route('ovt.index', ['from' => S::day(-1), 'to' => S::day(-1)]))->assertSee($old->number())->assertDontSee($today->number());
        $this->get(route('ovt.index', ['from' => S::day(5)]))->assertSee(__('common.ui.empty_no_results_title'));
        $this->get(route('ovt.index', ['from' => 'bukan-tanggal']))->assertOk()->assertSee($old->number());

        F::verify($today);
        $this->actingAs($viewer)->get(route('ovt.index'))->assertSee(__('ovt::ovt.ui.verified_line', ['count' => 120]));
    });

    it('shows the approval link and flags while waiting', function () {
        A::shift($this->me);
        $request = F::request($this->me, 0, '15:00', '18:00');
        Carbon::setTestNow('2026-11-02 09:00:00');

        $this->actingAs(F::supervisor())->get(route('ovt.show', $request))->assertOk()->assertSee(__('ovt::ovt.flag.overlaps_shift'))->assertSee(__('ovt::ovt.ui.approval'))
            ->assertDontSee('action="'.route('ovt.verify', $request).'"', false);
    });

    it('records actual hours for someone, then verifies with extra minutes and a reason', function () {
        $request = F::approved($this->me);
        F::workday($this->me, '19:00');
        $supervisor = F::supervisor();

        $this->actingAs($supervisor)->get(route('ovt.show', $request))->assertSee('action="'.route('ovt.realize', $request).'"', false);
        $this->actingAs($supervisor)->post(route('ovt.realize', $request), ['key' => 'r1'])->assertSessionHas('feedback.type', 'success')->assertRedirect(route('ovt.show', $request));
        $html = $this->actingAs($supervisor)->get(route('ovt.show', $request))->assertSee(__('ovt::ovt.flag.differs_from_plan'))->assertSee('name="extra_minutes"', false)->assertSee('max="60"', false)->getContent();
        preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $found);

        $this->actingAs($supervisor)->from(route('ovt.show', $request))->post(route('ovt.verify', $request), ['decision' => 'verify', 'extra_minutes' => 30, 'version' => $found[1], 'key' => 'v0'])->assertSessionHasErrors('note');
        $this->actingAs($supervisor)->post(route('ovt.verify', $request), ['decision' => 'verify', 'extra_minutes' => 30, 'note' => 'Disetujui koordinator', 'version' => $found[1], 'key' => 'v1'])->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->verified_minutes)->toBe(150);
        $this->actingAs($supervisor)->get(route('ovt.show', $request))->assertSee(__('ovt::ovt.status.verified'))->assertSee(__('ovt::ovt.ui.verified_line', ['count' => 150]))->assertSee('Disetujui koordinator')
            ->assertDontSee('action="'.route('ovt.verify', $request).'"', false);
    });

    it('tells the person who typed manual hours that someone else must verify', function () {
        S::published($this->me['placement'], 0, null, ['kind' => 'off']);
        $request = F::approved($this->me, 0, '09:00', '12:00');
        Carbon::setTestNow('2026-11-02 08:00:00');
        $typist = F::supervisor();
        F::realize($request, $typist, ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg')]);

        $this->actingAs($typist)->get(route('ovt.show', $request))->assertSee(__('ovt::ovt.ui.verify_by_other'))->assertDontSee('name="extra_minutes"', false)->assertSee(__('ovt::ovt.ui.decline'));
        $this->actingAs(F::supervisor())->get(route('ovt.show', $request))->assertSee('name="extra_minutes"', false)->assertDontSee(__('ovt::ovt.ui.verify_by_other'));
    });

    it('declines a realization with the dialog reason', function () {
        $request = F::approved($this->me);
        F::workday($this->me, '19:00');
        F::realize($request, $this->me['user']);
        $version = RecordVersion::of($request->fresh()->withoutRelations());

        $this->actingAs(F::supervisor())->post(route('ovt.verify', $request), ['decision' => 'decline', 'reason' => 'Tidak ada hasil kerja', 'version' => $version, 'key' => 'd1'])->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->getAttribute('status'))->toBe('declined')->and($request->fresh()->verification_note)->toBe('Tidak ada hasil kerja')->and($request->fresh()->verified_minutes)->toBe(0);
    });

    it('reverses an approved plan with a reason', function () {
        $request = F::approved($this->me);

        $this->actingAs(F::supervisor())->get(route('ovt.show', $request))->assertSee('action="'.route('ovt.cancel', $request).'"', false);
        $this->post(route('ovt.cancel', $request), ['reason' => 'Dibatalkan klien', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->getAttribute('status'))->toBe('cancelled');
        $this->get(route('ovt.show', $request))->assertSee('Dibatalkan klien')->assertDontSee('action="'.route('ovt.cancel', $request).'"', false);
    });

    it('serves manual evidence only through a short signed link, and audits it', function () {
        S::published($this->me['placement'], 0, null, ['kind' => 'off']);
        $request = F::approved($this->me, 0, '09:00', '12:00');
        Carbon::setTestNow('2026-11-02 08:00:00');
        F::realize($request, $this->me['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg')]);
        $viewer = F::viewer();

        $html = $this->actingAs($viewer)->get(route('ovt.show', $request))->assertSee(__('ovt::ovt.ui.view_evidence'))->assertDontSee($request->fresh()->evidence_path)->getContent();
        preg_match('#href="([^"]*/evidence\?[^"]*signature=[^"]*)"#', $html, $found);
        $url = html_entity_decode($found[1]);
        $this->actingAs($viewer)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        expect(AuditLog::where('action', 'overtime.evidence.viewed')->count())->toBe(1);
        Carbon::setTestNow(Carbon::now()->addMinutes(6));
        $this->actingAs($viewer)->get($url)->assertForbidden();
    });

    it('previews, exports once, and downloads the same file again', function () {
        $request = F::approved($this->me);
        F::workday($this->me, '19:00');
        F::realize($request, $this->me['user']);
        F::verify($request);
        $payroll = F::payroll();
        $period = ['from' => S::day(-7), 'to' => S::day(0)];

        $this->actingAs($payroll)->get(route('ovt.export', $period))->assertOk()->assertSee(__('ovt::ovt.ui.pending_line', ['count' => 1, 'minutes' => 120]))->assertSee(__('ovt::ovt.ui.export_empty'));
        $this->actingAs($payroll)->post(route('ovt.export.store'), $period + ['key' => 'x1'])->assertSessionHas('feedback.type', 'success')->assertRedirect(route('ovt.export'));
        $batch = OvertimeExport::sole();
        $this->actingAs($payroll)->get(route('ovt.export', $period))->assertSee(__('ovt::ovt.ui.pending_line', ['count' => 0, 'minutes' => 0]))->assertSee(route('ovt.export.download', $batch), false);

        $first = $this->actingAs($payroll)->get(route('ovt.export.download', $batch))->assertOk()->assertDownload()->streamedContent();
        $again = $this->actingAs($payroll)->get(route('ovt.export.download', $batch))->streamedContent();
        expect($first)->toContain('verified_minutes')->toContain($request->number())->and($again)->toBe($first)->and(AuditLog::where('action', 'overtime.export.downloaded')->count())->toBe(2);

        $this->actingAs($payroll)->from(route('ovt.export'))->post(route('ovt.export.store'), $period + ['key' => 'x2'])->assertSessionHasErrors('from');
        $this->actingAs($payroll)->get(route('ovt.show', $request))->assertSee(__('ovt::ovt.status.exported'))->assertDontSee('action="'.route('ovt.cancel', $request).'"', false);
    });

    it('lists unfinished overtime for review instead of leaving it out silently', function () {
        $older = F::approved($this->me, -1, '16:00', '17:00');
        F::realize($older, $this->me['user'], ['start_time' => '16:00', 'end_time' => '17:00', 'evidence' => A::selfie()]);
        F::verify($older);
        $open = F::approved($this->me);
        $rejected = F::request($this->me, 0, '19:00', '20:00');
        F::decide($rejected, 'reject');
        $payroll = F::payroll();

        $this->actingAs($payroll)->get(route('ovt.export', ['from' => S::day(0), 'to' => S::day(0)]))->assertSee(__('ovt::ovt.ui.unfinished_title'))->assertSee($open->number())
            ->assertSee(__('ovt::ovt.status.approved'))->assertDontSee($rejected->number())->assertSee(__('ovt::ovt.ui.older_line', ['count' => 1, 'minutes' => 60]));
        $this->get(route('ovt.export', ['from' => S::day(-7), 'to' => S::day(0)]))->assertSee($open->number())->assertDontSee(__('ovt::ovt.ui.older_line', ['count' => 1, 'minutes' => 60]));
        $this->get(route('ovt.export', ['from' => S::day(-20), 'to' => S::day(-10)]))->assertSee(__('ovt::ovt.ui.unfinished_none'))->assertDontSee($open->number());
    });

    it('opens from the Time menu next to leave', function () {
        $user = F::viewer();
        $this->actingAs($user)->get(route('ovt.index'))->assertOk()->assertSee(__('common.time.overtime'));
    });
});
