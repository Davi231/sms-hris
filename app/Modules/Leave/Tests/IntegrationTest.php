<?php

use App\Modules\Attendance\Actions\PreviewAttendanceImport;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\MyToday;
use App\Modules\Attendance\RecapReader;
use App\Modules\Leave\LeaveReader;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| LEV-004 dan "muncul di kalender" (LEV-003): cuti DISETUJUI menandai tanggal pada absensi dan jadwal tanpa mengubah jadwal; pengajuan yang
| belum disetujui tidak berpengaruh.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00'); // Senin 07.30 WIB
    F::boot();
    $this->me = F::worker();
    $this->shift = A::shift($this->me, 0);
    A::shift($this->me, 1);
    $this->type = F::type();
    F::balance($this->me, $this->type);
    $this->request = F::request($this->me, $this->type, 0, 0);
});

afterEach(fn () => Carbon::setTestNow());

it('has no effect while pending', function () {
    expect(app(LeaveReader::class)->approved([$this->me['employee']->id], S::day(), S::day(5)))->toBeEmpty()->and(A::clock($this->me)->state)->toBe('open');
});

it('stops clocking in, corrections, and imports on an approved leave day, keeping the schedule', function () {
    F::decide($this->request);

    expect(fn () => A::clock($this->me))->toThrow(ValidationException::class, __('att::att.errors.on_leave'))->and(AttendanceRecord::count())->toBe(0)
        ->and(app(MyToday::class)->for($this->me['employee'])['action'])->toBeNull()->and(app(MyToday::class)->for($this->me['employee'])['message'])->toBe(__('att::att.errors.on_leave'))
        ->and($this->shift->fresh()->state)->toBe('published');

    Carbon::setTestNow('2026-11-02 10:00:00');
    expect(fn () => app(SubmitAttendanceCorrection::class)->handle($this->me['user'], ['work_date' => S::day(), 'clock_in' => '08:00', 'reason' => 'x', 'evidence' => A::selfie()], 'c1'))->toThrow(ValidationException::class);
    $csv = "employee_number,work_date,clock_in,clock_out\n{$this->me['employee']->employee_number},".S::day().",08:00,16:00\n";
    expect(app(PreviewAttendanceImport::class)->handle(A::admin(), $csv)['rows'][0]['errors'])->toBe([__('att::att.errors.on_leave')]);
});

it('shows leave in the attendance summary and gives payroll the approved days only', function () {
    F::decide($this->request);
    Carbon::setTestNow('2026-11-04 03:00:00');
    $recap = app(RecapReader::class)->rows(A::admin(), ['from' => '2026-11-02', 'to' => '2026-11-03']);

    expect(collect($recap['days'])->pluck('status', 'date')->all())->toBe(['2026-11-02' => 'leave', '2026-11-03' => 'no_record'])->and($recap['employees'][0]['totals']['leave'])->toBe(1);
    $days = app(LeaveReader::class)->approved([$this->me['employee']->id], '2026-11-01', '2026-11-30');
    expect($days)->toHaveCount(1)->and($days->first()['date'])->toBe('2026-11-02')->and($days->first()['type'])->toBe($this->type->code)->and($days->first()['paid'])->toBeTrue();
});

it('marks the day on the schedule pages', function () {
    F::decide($this->request);
    $manager = S::viewer();

    $this->actingAs($manager)->get(route('shf.index'))->assertSee(__('lev::lev.ui.on_leave'));
    $this->actingAs($this->me['user'])->get(route('shf.mine'))->assertSee(__('lev::lev.ui.on_leave'));
});

it('refuses to approve when the day was worked in the meantime', function () {
    A::clock($this->me);

    expect(fn () => F::decide($this->request))->toThrow(ValidationException::class)->and($this->request->fresh()->status())->toBe('in_review');
});
