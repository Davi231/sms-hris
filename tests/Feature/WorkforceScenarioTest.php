<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Shift\ShiftReader;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\ShiftFixtures as S;

/*
| Skenario lintas modul exit gate Fase 2 (PRD D10: shift, absensi, koreksi, approval; shift malam dan multi-site).
| UAT-SHF: absensi lama memakai versi jadwal lama. E2E-02: shift malam dan mutasi efektif, histori site lama tetap ada.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00'); // 07.30 WIB
    A::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('keeps recorded attendance on the old shift version after an approved correction (UAT-SHF)', function () {
    $worker = A::worker();
    $old = A::shift($worker);
    A::clock($worker);
    Carbon::setTestNow('2026-11-02 09:05:00');
    $record = A::clock($worker, 'out');
    $start = $record->scheduled_start->toDateTimeString();

    Carbon::setTestNow('2026-11-04 03:00:00');
    $new = S::draft($worker['placement'], -2, S::template(['start_time' => '10:00', 'end_time' => '18:00', 'break_start' => '13:00']));
    app(SubmitShiftCorrection::class)->handle(S::admin(), ['from' => S::day(-2), 'to' => S::day(-2), 'employee_id' => $worker['employee']->id], 'Koreksi jam', 'uat-shf');
    app(ApprovalEngine::class)->decide(ApprovalRequest::where('transaction_type', 'shf.correction')->sole(), S::reviewer(), 'approve', null, 'uat-shf-approve');

    expect(app(ShiftReader::class)->on($worker['employee']->id, '2026-11-02')->id)->toBe($new->id)->and($old->fresh()->state)->toBe('superseded')
        ->and($record->fresh()->shift_entry_id)->toBe($old->id)->and($record->fresh()->scheduled_start->toDateTimeString())->toBe($start)->and($start)->toBe('2026-11-02 01:00:00');
});

it('ties a night shift to its origin across a mutation to a second site and zone, and isolates both sites (E2E-02)', function () {
    $at = fn (string $local, string $zone = 'Asia/Jakarta') => Carbon::setTestNow(Carbon::parse($local, $zone)->utc());
    $first = P::slot([], ['name' => 'Site A']);
    $second = P::slot([], ['name' => 'Site B', 'timezone' => 'Asia/Makassar']);
    $worker = A::worker($first);
    $night = S::published($worker['placement'], 0, S::night());

    $at('2026-11-02 21:55');
    $in = A::clock($worker);
    // Mutasi berlaku besok, diputuskan saat shift malam sedang berjalan.
    $moved = app(MutateAssignment::class)->handle(P::manager(), $worker['placement'], P::data($second, $worker['employee'], ['start_date' => '2026-11-03', 'reason' => 'Mutasi']), 'e2e-02', RecordVersion::of($worker['placement']->fresh()));
    $at('2026-11-03 06:05');
    $out = A::clock($worker, 'out');

    expect($out->id)->toBe($in->id)->and($out->state)->toBe('complete')->and($out->work_date->toDateString())->toBe('2026-11-02')->and($out->shift_entry_id)->toBe($night->id)->and($out->site_id)->toBe($first['site']->id)
        ->and($worker['placement']->fresh()->end_date->toDateString())->toBe('2026-11-02')->and($moved->employee_id)->toBe($worker['employee']->id)->and($moved->site_id)->toBe($second['site']->id);

    $at('2026-11-03 09:00');
    S::published($moved, 1);
    $at('2026-11-04 07:55', 'Asia/Makassar');
    $next = A::clock($worker);

    expect($next->site_id)->toBe($second['site']->id)->and($next->timezone)->toBe('Asia/Makassar')->and($next->work_date->toDateString())->toBe('2026-11-04')
        ->and($next->scheduled_start->toDateTimeString())->toBe('2026-11-04 00:00:00')->and(AttendanceRecord::count())->toBe(2)->and($out->fresh()->site_id)->toBe($first['site']->id);

    foreach ([[$first, $out, $next], [$second, $next, $out]] as [$slot, $visible, $hidden]) {
        $admin = A::admin([['site', $slot['site']->id]]);
        $this->actingAs($admin)->get(route('att.show', $visible))->assertOk();
        $this->actingAs($admin)->get(route('att.show', $hidden))->assertNotFound();
    }
});
