<?php

use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\SaveAttendancePolicy;
use App\Modules\Attendance\AttendanceStatus;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\MyToday;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as S;

/*
| ATT-001 clock in/out dan ATT-002 validasi lokasi: waktu server, satu catatan per shift terbit, retry tidak menambah, di luar radius jadi
| exception (atau ditolak bila dikonfigurasi), tanpa lokasi tidak ada absensi, selfie mengikuti kebijakan site. UAT-ATT: shift 22-06.
*/

beforeEach(function () {
    Carbon::setTestNow(F::NOW);
    F::boot();
    $this->me = F::worker();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function attErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

describe('clock in and out', function () {
    it('records server time once, tied to the published shift', function () {
        $shift = F::shift($this->me);
        $row = F::clock($this->me, 'in', ['occurred_at' => '2020-01-01 00:00:00', 'clock_in_at' => '2020-01-01 00:00:00'], 'same');

        expect($row->clock_in_at->toDateTimeString())->toBe('2026-11-02 00:30:00')->and($row->shift_entry_id)->toBe($shift->id)->and($row->work_date->toDateString())->toBe(S::day())
            ->and($row->state)->toBe('open')->and($row->needs_review)->toBeFalse()->and($row->exceptions)->toBe([])->and($row->site_id)->toBe($shift->site_id)
            ->and(F::clock($this->me, 'in', [], 'same'))->toBeNull()
            ->and(attErrors(fn () => F::clock($this->me, 'in')))->toHaveKey('type')
            ->and(AttendanceRecord::count())->toBe(1)->and(AttendanceEvent::count())->toBe(1);

        Carbon::setTestNow('2026-11-02 09:05:00');
        $out = F::clock($this->me, 'out');
        expect($out->id)->toBe($row->id)->and($out->state)->toBe('complete')->and($out->clock_out_at->toDateTimeString())->toBe('2026-11-02 09:05:00')
            ->and(attErrors(fn () => F::clock($this->me, 'out')))->toHaveKey('type')->and(AttendanceEvent::count())->toBe(2)
            ->and(AuditLog::where('action', 'attendance.clocked')->count())->toBe(2);
    });

    it('keeps the evidence append-only', function () {
        F::shift($this->me);
        F::clock($this->me);
        $event = AttendanceEvent::sole();

        expect(fn () => $event->update(['latitude' => 0]))->toThrow(RecordLockedException::class)->and(fn () => $event->delete())->toThrow(RecordLockedException::class);
    });

    it('needs a published shift and an open window', function () {
        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type');

        S::draft($this->me['placement'], 0);
        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type');

        F::shift($this->me);
        Carbon::setTestNow('2026-11-01 23:59:00'); // 06.59 WIB, jendela buka 07.00
        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type');
        Carbon::setTestNow('2026-11-02 09:01:00'); // 16.01 WIB, shift selesai
        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type')->and(AttendanceRecord::count())->toBe(0)
            ->and(AuditLog::where('action', 'attendance.refused')->count())->toBe(4);

        Carbon::setTestNow('2026-11-02 00:00:00');
        expect(F::clock($this->me)->state)->toBe('open');
    });

    it('refuses a day off', function () {
        S::published($this->me['placement'], 0, null, ['kind' => 'off']);

        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type');
    });

    it('ties the next-day clock out of a night shift to the day it started (UAT-ATT)', function () {
        F::shift($this->me, 0, S::night());
        F::shift($this->me, 1, S::night());
        Carbon::setTestNow('2026-11-02 15:00:00'); // 22.00 WIB tanggal 2
        $row = F::clock($this->me);
        Carbon::setTestNow('2026-11-02 23:10:00'); // 06.10 WIB tanggal 3

        $out = F::clock($this->me, 'out');
        expect($out->id)->toBe($row->id)->and($out->work_date->toDateString())->toBe('2026-11-02')->and($out->state)->toBe('complete')->and(AttendanceRecord::count())->toBe(1);

        Carbon::setTestNow('2026-11-03 14:30:00');
        expect(F::clock($this->me)->work_date->toDateString())->toBe('2026-11-03');
    });

    it('stops accepting a clock out after the grace period and calls the record incomplete', function () {
        F::shift($this->me);
        $row = F::clock($this->me);
        Carbon::setTestNow('2026-11-02 16:59:00'); // 23.59 WIB: 8 jam kurang 1 menit setelah 16.00
        expect(app(AttendanceStatus::class)->of($row->fresh()))->toBe('in_progress');

        Carbon::setTestNow('2026-11-02 17:01:00');
        expect(attErrors(fn () => F::clock($this->me, 'out')))->toHaveKey('type')->and(app(AttendanceStatus::class)->of($row->fresh()))->toBe('incomplete');
    });

    it('marks lateness without touching pay, using the tolerance in force', function () {
        F::shift($this->me);
        Carbon::setTestNow('2026-11-02 01:12:00'); // 08.12 WIB
        $row = F::clock($this->me);
        $status = app(AttendanceStatus::class);

        expect($status->of($row))->toBe('in_progress')->and($status->lateMinutes($row))->toBe(12)->and($row->needs_review)->toBeFalse();
        Carbon::setTestNow('2026-11-02 09:00:00');
        $row = F::clock($this->me, 'out');
        expect($status->of($row))->toBe('late')->and($status->workedMinutes($row))->toBe(8 * 60 - 12 - 60);
        F::parameter('att.late_tolerance_minutes', 15);
        expect($status->of($row))->toBe('present')->and($status->lateMinutes($row))->toBe(0);
    });

    it('lets only the owner of a linked active employee clock', function () {
        F::shift($this->me);
        $stranger = F::portalUser();
        $manager = O::user(['ATT.view', 'ATT.review']);

        expect(attErrors(fn () => app(ClockAttendance::class)->handle($stranger, ['type' => 'in'] + F::INSIDE, 'a')))->toHaveKey('type')
            ->and(fn () => app(ClockAttendance::class)->handle($manager, ['type' => 'in'] + F::INSIDE, 'b'))->toThrow(AuthorizationException::class);

        $this->me['employee']->update(['status' => 'inactive']);
        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('type')->and(AttendanceRecord::count())->toBe(0);
    });
});

it('offers the next shift instead of closing a forgotten one that already ended', function () {
    F::shift($this->me, 0, S::night()); // 22.00 - 06.00
    F::shift($this->me, 1, S::template(['start_time' => '13:00', 'end_time' => '21:00', 'break_start' => null, 'break_minutes' => 0]));
    Carbon::setTestNow('2026-11-02 15:00:00');
    $night = F::clock($this->me);
    $today = app(MyToday::class);

    Carbon::setTestNow('2026-11-02 22:30:00'); // 05.30 WIB, shift malam masih berjalan
    expect($today->for($this->me['employee'])['action'])->toBe('out');

    Carbon::setTestNow('2026-11-03 05:30:00'); // 12.30 WIB: jendela shift siang terbuka, batas clock out malam (14.00) belum lewat
    expect($today->for($this->me['employee'])['action'])->toBe('in')->and(F::clock($this->me)->work_date->toDateString())->toBe('2026-11-03')
        ->and($night->fresh()->clock_out_at)->toBeNull()->and($today->for($this->me['employee'])['record']->work_date->toDateString())->toBe('2026-11-03');
});

describe('location', function () {
    beforeEach(fn () => F::shift($this->me));

    it('stores the distance inside the radius', function () {
        $event = F::clock($this->me)->events()->first();

        expect($event->location_result)->toBe('inside')->and($event->distance_m)->toBeLessThan(5)->and($event->radius_m)->toBe(100)->and($event->geofence_id)->not->toBeNull();
    });

    it('accepts outside the radius as an exception to review by default', function () {
        $row = F::clock($this->me, 'in', F::OUTSIDE);

        expect($row->exceptions)->toBe(['outside_radius'])->and($row->needs_review)->toBeTrue()->and($row->events()->first()->distance_m)->toBeGreaterThan(1000);
        Carbon::setTestNow('2026-11-02 09:00:00');
        expect(F::clock($this->me, 'out')->needs_review)->toBeTrue();
    });

    it('rejects outside the radius when configured so', function () {
        F::parameter('att.outside_radius', 'reject');

        expect(attErrors(fn () => F::clock($this->me, 'in', F::OUTSIDE)))->toHaveKey('location')->and(AttendanceRecord::count())->toBe(0)
            ->and(F::clock($this->me)->needs_review)->toBeFalse();
    });

    it('never records attendance without a location', function (array $bad) {
        expect(attErrors(fn () => app(ClockAttendance::class)->handle($this->me['user'], ['type' => 'in'] + $bad, 'x')))->toHaveKey('location')
            ->and(AttendanceRecord::count())->toBe(0)->and(AttendanceEvent::count())->toBe(0);
    })->with([[[]], [['latitude' => '', 'longitude' => '']], [['latitude' => '95', 'longitude' => '106']], [['latitude' => '-6.2', 'longitude' => 'abc']]]);

    it('flags poor accuracy only when a limit is configured', function () {
        F::parameter('att.max_accuracy_m', 50);
        $row = F::clock($this->me, 'in', ['accuracy' => 400] + F::INSIDE);

        expect($row->exceptions)->toBe(['low_accuracy'])->and($row->needs_review)->toBeTrue();
    });

    it('keeps the location of a mobile placement without a radius check', function () {
        $roaming = F::worker(null, ['location_mode' => 'mobile']);
        F::shift($roaming);
        $row = F::clock($roaming, 'in', F::OUTSIDE);

        expect($row->needs_review)->toBeFalse()->and($row->events()->first()->location_result)->toBe('mobile')->and($row->events()->first()->distance_m)->toBeNull();
    });
});

describe('selfie', function () {
    beforeEach(fn () => F::shift($this->me));

    it('is not asked for, and not stored, unless the site requires it', function () {
        $event = F::clock($this->me, 'in', ['photo' => F::selfie()])->events()->first();

        expect($event->photo_path)->toBeNull()->and(Storage::disk('attendance')->allFiles())->toBe([]);
    });

    it('is required on both ends for a site that demands it, and stored privately without metadata', function () {
        F::requireSelfie($this->me['slot']['site']->id);

        expect(attErrors(fn () => F::clock($this->me)))->toHaveKey('photo');
        $event = F::clock($this->me, 'in', ['photo' => F::selfie()])->events()->first();
        Storage::disk('attendance')->assertExists($event->photo_path);
        expect($event->photo_sha256)->toHaveLength(64)->and($event->photo_path)->not->toContain('selfie.jpg')->and(Storage::disk('attendance')->mimeType($event->photo_path))->toBe('image/jpeg');
        Carbon::setTestNow('2026-11-02 09:00:00');
        expect(attErrors(fn () => F::clock($this->me, 'out')))->toHaveKey('photo');
    });

    it('refuses files that are not images', function () {
        F::requireSelfie($this->me['slot']['site']->id);

        foreach ([UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'), UploadedFile::fake()->create('big.jpg', 6000)] as $bad) {
            expect(attErrors(fn () => F::clock($this->me, 'in', ['photo' => $bad])))->toHaveKey('photo');
        }

        expect(AttendanceRecord::count())->toBe(0)->and(Storage::disk('attendance')->allFiles())->toBe([]);
    });

    it('follows the policy version in force on the work date, set only with permission', function () {
        $site = $this->me['slot']['site']->id;
        app(SaveAttendancePolicy::class)->handle(F::admin(), $site, true, S::day(5), 'Mulai minggu depan', 'p1');

        expect(F::clock($this->me)->state)->toBe('open')
            ->and(fn () => app(SaveAttendancePolicy::class)->handle(F::viewer(), $site, false, S::day(), 'x', 'p2'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveAttendancePolicy::class)->handle(F::admin([['site', $site + 99]]), $site, false, S::day(), 'x', 'p3'))->toThrow(AuthorizationException::class)
            ->and(attErrors(fn () => app(SaveAttendancePolicy::class)->handle(F::admin(), $site, false, S::day(-1), 'x', 'p4')))->toHaveKey('effective_from')
            ->and(attErrors(fn () => app(SaveAttendancePolicy::class)->handle(F::admin(), $site, false, S::day(), ' ', 'p5')))->toHaveKey('reason');
    });
});
