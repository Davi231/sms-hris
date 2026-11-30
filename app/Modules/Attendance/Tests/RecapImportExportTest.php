<?php

use App\Modules\Attendance\Actions\ApplyAttendanceImport;
use App\Modules\Attendance\Actions\ExportAttendance;
use App\Modules\Attendance\Actions\PreviewAttendanceImport;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\RecapReader;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| ATT-004 rekap menurut jadwal (hadir, terlambat, tidak lengkap, belum ada catatan, libur) dan ATT-005 impor/ekspor: preview, galat per baris,
| audit, dan scope. Ekspor tidak memuat lokasi atau foto.
*/

beforeEach(function () {
    Carbon::setTestNow(F::NOW);
    F::boot();
    $this->me = F::worker();
    $this->me['employee']->update(['full_name' => '=Rumus Berbahaya']);
    F::shift($this->me, 0);
    F::shift($this->me, 1);
    S::published($this->me['placement'], 2, null, ['kind' => 'off']);
    F::shift($this->me, 3);
    F::shift($this->me, 4);
    F::shift($this->me, 7);
});

afterEach(fn () => Carbon::setTestNow());

/** Hari 0 hadir, hari 1 terlambat, hari 3 tanpa clock out, hari 4 tanpa catatan. Lalu waktu dipindah ke hari 5. */
function attWeek(array $worker): void
{
    F::clock($worker);
    Carbon::setTestNow('2026-11-02 09:00:00');
    F::clock($worker, 'out');
    Carbon::setTestNow('2026-11-03 01:20:00');
    F::clock($worker);
    Carbon::setTestNow('2026-11-03 09:00:00');
    F::clock($worker, 'out');
    Carbon::setTestNow('2026-11-05 00:55:00');
    F::clock($worker);
    Carbon::setTestNow('2026-11-07 03:00:00');
}

it('reports each scheduled day by schedule, with totals', function () {
    attWeek($this->me);
    $recap = app(RecapReader::class)->rows(F::admin(), ['from' => '2026-11-02', 'to' => '2026-11-09']);
    $mine = $recap['employees'][0];

    expect(collect($recap['days'])->pluck('status', 'date')->all())->toBe([
        '2026-11-02' => 'present', '2026-11-03' => 'late', '2026-11-04' => 'off', '2026-11-05' => 'incomplete', '2026-11-06' => 'no_record', '2026-11-09' => 'scheduled',
    ])->and($mine['totals'])->toMatchArray(['present' => 1, 'late' => 1, 'incomplete' => 1, 'no_record' => 1, 'off' => 1])->and($mine['late_minutes'])->toBe(20)
        ->and($mine['worked_minutes'])->toBe((510 - 60) + (460 - 60));
});

it('limits recap and export to the scope and a sane range', function () {
    $other = F::worker();
    F::shift($other, 0);
    $local = F::admin([['site', $this->me['placement']->site_id]]);

    expect(app(RecapReader::class)->rows($local, ['from' => S::day(), 'to' => S::day()])['employees'])->toHaveCount(1)
        ->and(app(RecapReader::class)->rows(F::admin(), ['from' => S::day(), 'to' => S::day()])['employees'])->toHaveCount(2)
        ->and(fn () => app(RecapReader::class)->rows($local, ['from' => S::day(), 'to' => S::day(90)]))->toThrow(ValidationException::class)
        ->and(fn () => app(ExportAttendance::class)->handle(F::viewer(), ['from' => S::day(), 'to' => S::day()]))->toThrow(AuthorizationException::class);
});

it('does not call a day empty when its record lies outside the viewer scope', function () {
    F::clock($this->me);
    $record = AttendanceRecord::sole();
    $elsewhere = AssignmentFixtures::slot();
    $record->update(['site_id' => $elsewhere['site']->id, 'project_id' => $elsewhere['project']->id]); // catatan pindah site (mis. jadwal direvisi)
    $local = F::admin([['site', $this->me['placement']->site_id]]);

    expect(app(RecapReader::class)->rows($local, ['from' => S::day(), 'to' => S::day()])['days'])->toBe([])
        ->and(app(RecapReader::class)->rows(F::admin(), ['from' => S::day(), 'to' => S::day()])['days'])->toHaveCount(1);
});

it('exports a safe CSV without location data and records it', function () {
    attWeek($this->me);
    $lines = app(ExportAttendance::class)->handle(F::admin(), ['from' => '2026-11-02', 'to' => '2026-11-03']);

    expect($lines)->toHaveCount(3)->and($lines[0])->toContain('employee_number', 'status', 'late_minutes')->not->toContain('latitude', 'longitude', 'photo')
        ->and($lines[1][1])->toBe("'=Rumus Berbahaya")->and(implode(',', $lines[1]))->toContain('08:00', '16:00', 'present')->not->toContain('-6.2')
        ->and(AuditLog::where('action', 'attendance.exported')->sole()->critical)->toBeTrue();
});

describe('import', function () {
    beforeEach(function () {
        Carbon::setTestNow('2026-11-04 03:00:00');
        $this->number = $this->me['employee']->employee_number;
        $this->csv = fn (array $rows) => "employee_number,work_date,clock_in,clock_out\n".implode("\n", array_map(fn ($r) => implode(',', $r), $rows))."\n";
    });

    it('previews, then writes completed records awaiting validation', function () {
        $file = ($this->csv)([[$this->number, '2026-11-02', '07:55', '16:05'], [$this->number, '2026-11-03', '08:00', '']]);
        $preview = app(PreviewAttendanceImport::class)->handle(F::admin(), $file);

        expect($preview['valid'])->toBeTrue()->and(AttendanceRecord::count())->toBe(0);
        expect(app(ApplyAttendanceImport::class)->handle(F::admin(), $file, 'i1'))->toBe(['created' => 2, 'skipped' => 0])
            ->and(AttendanceRecord::orderBy('work_date')->pluck('state')->all())->toBe(['complete', 'open'])->and(AttendanceRecord::first()->source)->toBe('import')
            ->and(AttendanceEvent::where('source', 'import')->count())->toBe(3)->and(AttendanceEvent::whereNotNull('latitude')->count())->toBe(0)
            ->and(app(ApplyAttendanceImport::class)->handle(F::admin(), $file, 'i1'))->toBeNull();
    });

    it('explains every bad row and writes nothing by default', function () {
        $outsider = F::worker();
        $file = ($this->csv)([
            [$this->number, '2026-11-02', '08:00', '16:00'], [$this->number, '2026-11-02', '08:00', '16:00'], [$this->number, '2026-11-04', '08:00', ''],
            [$this->number, '2026-11-03', '25:00', ''], [$this->number, '2026-11-01', '08:00', ''], ['EMP-999999', '2026-11-02', '08:00', ''],
            [$outsider['employee']->employee_number, '2026-11-02', '08:00', ''],
        ]);
        $local = F::admin([['site', $this->me['placement']->site_id]]);
        $preview = app(PreviewAttendanceImport::class)->handle($local, $file);

        expect($preview['valid_count'])->toBe(1)->and($preview['rows'][5]['errors'])->toBe($preview['rows'][6]['errors'])
            ->and(fn () => app(ApplyAttendanceImport::class)->handle($local, $file, 'i1'))->toThrow(ValidationException::class)->and(AttendanceRecord::count())->toBe(0);

        F::parameter('att.import_commit_mode', 'valid_only');
        expect(app(ApplyAttendanceImport::class)->handle($local, $file, 'i2'))->toBe(['created' => 1, 'skipped' => 6]);
    });

    it('never overwrites an existing record', function () {
        $file = ($this->csv)([[$this->number, '2026-11-02', '08:00', '16:00']]);
        app(ApplyAttendanceImport::class)->handle(F::admin(), $file, 'i1');

        expect(app(PreviewAttendanceImport::class)->handle(F::admin(), $file)['valid_count'])->toBe(0);
    });

    it('needs the import permission', function () {
        expect(fn () => app(PreviewAttendanceImport::class)->handle(F::viewer(), ($this->csv)([[$this->number, '2026-11-02', '08:00', '']])))->toThrow(AuthorizationException::class);
    });
});
