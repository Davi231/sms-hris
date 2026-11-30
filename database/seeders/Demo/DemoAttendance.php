<?php

namespace Database\Seeders\Demo;

use App\Modules\Attendance\Actions\ClockAttendance;
use App\Modules\Attendance\Actions\ReviewAttendance;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Overtime\Actions\RealizeOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Work\Actions\AddWorkPhotos;
use App\Modules\Work\Actions\ReviewWorkReport;
use App\Modules\Work\Actions\SaveWorkReport;
use App\Modules\Work\Actions\SubmitWorkReport;
use App\Support\Concurrency\RecordVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cuti, riwayat absensi (tepat waktu, terlambat, tidak hadir, lupa clock out, di luar radius), lembur, laporan kerja,
 * dan pengajuan yang sengaja dibiarkan menunggu agar dapat diputuskan lewat akun dev.
 */
final class DemoAttendance
{
    private LeaveType $leaveType;

    /** @var array<string, true> "username:tanggal" yang cuti */
    private array $onLeave = [];

    /** Hari karyawan2 lupa clock out, dibiarkan untuk diputuskan lewat koreksi. */
    private ?string $forgot = null;

    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $this->leaveType = LeaveType::query()->where('code', 'DEMO-CT')->sole();
        $this->approvedLeave();
        $this->history();
        $this->reviewHistory();
        $this->pending();
    }

    private function approvedLeave(): void
    {
        $past = $this->demo->historyStart->addDays(8);
        $past = $past->dayOfWeekIso === 7 ? $past->addDay() : $past;
        $this->leave('karyawan2', $past->toDateString(), $past->toDateString(), $past->subDays(4)->toDateString(), approve: true);
        $this->leave('karyawan6', $this->demo->day(), $this->demo->day(1), $this->demo->day(-5), approve: true);
    }

    private function leave(string $username, string $from, string $to, ?string $submittedOn, bool $approve): void
    {
        $submittedOn === null ? $this->demo->now() : $this->demo->at($submittedOn, '10:00');
        $request = app(SubmitLeaveRequest::class)->handle($this->demo->users[$username], null, ['employee_id' => $this->demo->employees[$username]->id, 'leave_type_id' => $this->leaveType->id,
            'start_date' => $from, 'end_date' => $to, 'reason' => 'Keperluan keluarga (demo)'], $this->demo->key());

        if (! $approve) {
            return;
        }

        $this->demo->approve($request);

        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $this->onLeave[$username.':'.$d->toDateString()] = true;
        }
    }

    private function history(): void
    {
        $users = collect($this->demo->placements)->mapWithKeys(fn ($p, string $username) => [$p->employee_id => $username]);
        $shifts = ShiftEntry::query()->where('site_id', $this->demo->site->id)->where('state', 'published')->where('kind', 'shift')
            ->whereDate('work_date', '>=', $this->demo->historyStart->toDateString())->whereDate('work_date', '<', $this->demo->day())->orderBy('work_date')->orderBy('employee_id')->get();
        $mine = fn (string $username) => $this->workdays($shifts, $users, $username);

        // Hari lembur dan hari lupa clock out karyawan2 ditentukan dulu agar ceritanya pasti ada.
        $overtime = $mine('karyawan2')->reverse()->first(fn (string $d) => $d <= $this->demo->day(-3));
        $forgot = $this->forgot = $mine('karyawan2')->reverse()->first(fn (string $d) => $d !== $overtime);
        $reportDays = ['karyawan' => $mine('karyawan')->slice(-3)->values()->all(), 'karyawan2' => $mine('karyawan2')->slice(-2)->values()->all()];

        foreach ($shifts as $shift) {
            $username = $users[$shift->employee_id];
            $date = $shift->work_date->toDateString();

            if (isset($this->onLeave[$username.':'.$date])) {
                continue;
            }

            $this->day($username, $date, $shift, $username === 'karyawan2' && $date === $overtime, $username === 'karyawan2' && $date === $forgot, in_array($date, $reportDays[$username] ?? [], true));

            if (in_array($date, $reportDays[$username] ?? [], true)) {
                $this->report($username, $date, approve: $date !== end($reportDays[$username]));
            }
        }

        // Hari ini hanya karyawan7 yang sudah masuk (bila shiftnya sudah mulai), agar rekap hari ini tidak kosong; lainnya untuk Anda uji.
        $today = ShiftEntry::query()->where('employee_id', $this->demo->employees['karyawan7']->id)->where('state', 'published')->where('kind', 'shift')->whereDate('work_date', $this->demo->day())->first();

        if ($today !== null && $this->demo->realNow->gte($today->starts_at) && $this->demo->realNow->lte($today->ends_at)) {
            $this->clock('karyawan7', 'in', $today->starts_at->toImmutable()->subMinutes(5));
        }

        if ($forgot !== null) {
            $this->demo->now();
            app(SubmitAttendanceCorrection::class)->handle($this->demo->users['karyawan2'], ['work_date' => $forgot, 'clock_out' => '15:00', 'reason' => 'Baterai ponsel habis saat pulang (demo)',
                'evidence' => $this->demo->photo('bukti koreksi')], $this->demo->key());
        }
    }

    /** @param Collection<int, ShiftEntry> $shifts @return Collection<int, string> */
    private function workdays(Collection $shifts, Collection $users, string $username): Collection
    {
        return $shifts->filter(fn (ShiftEntry $s) => $users[$s->employee_id] === $username)->map(fn (ShiftEntry $s) => $s->work_date->toDateString())
            ->reject(fn (string $d) => isset($this->onLeave[$username.':'.$d]))->values();
    }

    private function day(string $username, string $date, ShiftEntry $shift, bool $overtime, bool $forgot, bool $mustAttend): void
    {
        $roll = crc32($username.$date) % 100; // pola tetap, bukan acak
        $normal = $overtime || $forgot || $mustAttend;

        if (! $normal && $roll < 5) {
            return; // tidak hadir
        }

        $start = $shift->starts_at->toImmutable();
        $late = ! $normal && $roll < 15;
        $outside = ! $normal && $roll >= 18 && $roll < 21;
        $this->clock($username, 'in', $late ? $start->addMinutes(10 + $roll * 2) : $start->subMinutes($roll % 12), $outside);

        if ($forgot || (! $normal && $roll >= 15 && $roll < 18)) {
            return;
        }

        $end = $shift->ends_at->toImmutable();

        if ($overtime) {
            $this->overtime($username, $date, $end);

            return;
        }

        $this->clock($username, 'out', $end->addMinutes($roll % 15), $outside);
    }

    private function clock(string $username, string $type, CarbonImmutable $at, bool $outside = false): void
    {
        if ($at->gt($this->demo->realNow)) {
            return; // belum terjadi (mis. shift malam kemarin belum selesai)
        }

        $this->demo->travel($at);
        $site = DemoContext::location();
        app(ClockAttendance::class)->handle($this->demo->users[$username], ['type' => $type, 'latitude' => $site['latitude'] + ($outside ? 0.01 : 0), 'longitude' => $site['longitude'], 'accuracy' => 10], $this->demo->key());
    }

    private function overtime(string $username, string $date, CarbonImmutable $end): void
    {
        $this->demo->travel($end->subHour());
        $from = $end->setTimezone(DemoContext::ZONE);
        $request = app(SubmitOvertime::class)->handle($this->demo->users[$username], null, ['work_date' => $date, 'start_time' => $from->format('H:i'), 'end_time' => $from->addHours(2)->format('H:i'),
            'reason' => 'Serah terima dan patroli tambahan (demo)'], $this->demo->key());
        $this->demo->approve($request);
        $this->clock($username, 'out', $end->addMinutes(125));
        $this->demo->travel($end->addMinutes(130)->min($this->demo->realNow));
        app(RealizeOvertime::class)->handle($this->demo->checker, $request->fresh(), [], $this->demo->key());
        app(VerifyOvertime::class)->handle($this->demo->checker, $request->fresh(), 'verify', 0, null, $this->demo->key(), RecordVersion::of($request->fresh()->withoutRelations()));
    }

    private function report(string $username, string $date, bool $approve): void
    {
        $this->demo->at($date, '16:00');
        $user = $this->demo->users[$username];
        $template = FormTemplate::query()->where('code', 'DEMO-LAP')->sole();
        $fields = $template->versionOn($date)->fields()->pluck('key', 'type'); // satu isian per jenis
        $answers = [$fields['text'] => 'Area aman, tidak ada kejadian (demo)', $fields['number'] => '12'];
        $report = app(SaveWorkReport::class)->handle($user, null, ['template_id' => $template->id, 'work_date' => $date, 'answers' => $answers], $this->demo->key())['report'];
        app(AddWorkPhotos::class)->handle($user, $report->fresh(), [$fields['photo'] => [$this->demo->photo('foto laporan')]], $this->demo->key());
        $report = app(SubmitWorkReport::class)->handle($user, $report->fresh(), $this->demo->key());

        if ($approve) {
            $fresh = $report->fresh();
            app(ReviewWorkReport::class)->handle($this->demo->checker, $fresh, 'approve', null, $this->demo->key(), RecordVersion::of($fresh, $fresh->current()));
        }
    }

    /**
     * Bulan lalu ditutup (syarat payroll): catatan lengkap divalidasi, yang tidak pernah clock out ditolak. Catatan bulan
     * berjalan yang bermasalah dibiarkan untuk ditinjau, begitu juga hari yang menunggu koreksi.
     */
    private function reviewHistory(): void
    {
        $this->demo->now();
        $closed = fn (string $state) => AttendanceRecord::query()->where('site_id', $this->demo->site->id)->where('state', $state)
            ->whereDate('work_date', '<', $this->demo->monthStart()->toDateString())->orderBy('id');

        $this->review($closed('complete')->get(), 'validate', null);
        $this->review($closed('open')->where('scheduled_end', '<', $this->demo->realNow->subHours(8))->get()
            ->reject(fn (AttendanceRecord $r) => $r->employee_id === $this->demo->employees['karyawan2']->id && $r->work_date->toDateString() === $this->forgot),
            'reject', 'Tidak clock out (demo)');
    }

    /** @param Collection<int, AttendanceRecord> $records */
    private function review(Collection $records, string $decision, ?string $note): void
    {
        foreach ($records->chunk(50) as $rows) {
            app(ReviewAttendance::class)->handle($this->demo->checker, $rows->mapWithKeys(fn (AttendanceRecord $r) => [$r->id => RecordVersion::of($r->withoutRelations())])->all(), $decision, $note, $this->demo->key());
        }
    }

    private function pending(): void
    {
        $this->leave('karyawan3', $this->demo->day(7), $this->demo->day(8), null, approve: false);
        $this->demo->now();
        app(SubmitOvertime::class)->handle($this->demo->users['karyawan2'], null, ['work_date' => $this->demo->day(1), 'start_time' => '15:00', 'end_time' => '17:00',
            'reason' => 'Pengamanan acara (demo)'], $this->demo->key());
    }
}
