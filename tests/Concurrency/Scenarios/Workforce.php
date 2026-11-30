<?php

namespace Tests\Concurrency\Scenarios;

use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Leave\LeaveLedger;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Overtime\Models\OvertimeExport;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Tests\Concurrency\Race;
use Tests\Concurrency\Runner;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures as L;
use Tests\Support\OvertimeFixtures as O;
use Tests\Support\ShiftFixtures as S;

/** Skenario Fase 2: SHF, ATT, LEV, OVT. Tiap skenario mengembalikan [lulus, hasil proses, keadaan]. */
final class Workforce
{
    public function __construct(private readonly Race $race) {}

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    public function all(): array
    {
        $now = Runner::NOW;
        $later = '2026-11-02 08:00:00';
        $ledger = app(LeaveLedger::class);
        $statuses = fn (array $r) => collect($r)->pluck('status')->sort()->values()->all();
        $one = ['ok', 'validation'];
        $both = ['ok', 'ok'];

        $pending = function (array $worker, $type, int $from, int $to) {
            $leave = L::request($worker, $type, $from, $to);

            return [$leave, ApprovalRequest::where('transaction_type', 'lev.request')->where('subject_id', $leave->id)->sole()];
        };

        return [
            'F2 UAT-LEV: dua pengajuan cuti, saldo hanya cukup satu' => function () use ($now, $ledger, $statuses, $one) {
                $w = L::worker();
                $type = L::type();
                $balance = L::balance($w, $type, 5);
                $base = ['op' => 'leave', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id];
                $r = $this->race->run([$base + ['from' => S::day(1), 'to' => S::day(4)], $base + ['from' => S::day(8), 'to' => S::day(11)]]);
                $available = $ledger->summary(LeaveBalance::findOrFail($balance->id))['available'];

                return [$statuses($r) === $one && $available === 1, $r, "sisa saldo {$available}"];
            },
            'F2 LEV: dua pengajuan pada tanggal yang bertumpang tindih' => function () use ($now, $statuses, $one) {
                $w = L::worker();
                $type = L::type();
                L::balance($w, $type, 20);
                $base = ['op' => 'leave', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id];
                $r = $this->race->run([$base + ['from' => S::day(1), 'to' => S::day(3)], $base + ['from' => S::day(3), 'to' => S::day(5)]]);
                $count = LeaveRequest::where('employee_id', $w['employee']->id)->count();

                return [$statuses($r) === $one && $count === 1, $r, "permintaan {$count}"];
            },
            'F2 LEV: dua penyetuju memutuskan bersamaan (setuju vs tolak)' => function () use ($now, $ledger, $pending) {
                $w = L::worker();
                $type = L::type();
                $balance = L::balance($w, $type, 10);
                [$leave, $approval] = $pending($w, $type, 1, 2);
                $base = ['op' => 'decide', 'now' => $now, 'delay_after' => 'approval_requests', 'approval' => $approval->id];
                $r = $this->race->run([$base + ['user' => L::supervisor()->id, 'decision' => 'approve'], $base + ['user' => L::supervisor()->id, 'decision' => 'reject']]);
                $decisions = ApprovalDecision::where('request_id', $approval->id)->count();
                $s = $ledger->summary(LeaveBalance::findOrFail($balance->id));
                $status = $leave->fresh()->getAttribute('status');
                $consistent = $status === 'approved' ? [$s['reserved'], $s['used']] === [0, 2] : ($status === 'rejected' && [$s['reserved'], $s['used']] === [0, 0]);

                return [collect($r)->where('status', 'ok')->count() === 1 && $decisions === 1 && $consistent, $r, "keputusan {$decisions}, status {$status}, terpakai {$s['used']}"];
            },
            'F2 OVT: ekspor payroll saat lembur terverifikasi dibatalkan' => function () use ($now, $later) {
                Carbon::setTestNow($now);
                $w = O::worker();
                $item = O::approved($w, 0, '09:00', '12:00');
                Carbon::setTestNow($later);
                O::realize($item, $w['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie()]);
                O::verify($item);
                $r = $this->race->run([
                    ['op' => 'ot-withdraw', 'now' => $later, 'delay_after' => 'overtime_requests', 'user' => O::supervisor()->id, 'request' => $item->id],
                    ['op' => 'ot-export', 'wait' => 200000, 'now' => $later, 'delay_after' => 'overtime_requests', 'user' => O::payroll()->id, 'from' => S::day(0), 'to' => S::day(0)],
                ]);
                $row = $item->fresh();
                // Salah satu menang: dibatalkan (tidak masuk batch) atau sudah diekspor (tidak dapat dibatalkan).
                $consistent = $row->getAttribute('status') === 'cancelled' ? $row->export_id === null : ($row->getAttribute('status') === 'exported' && $row->export_id !== null);
                Carbon::setTestNow($now);

                // Ekspor boleh mencakup lembur skenario lain pada tanggal itu, jadi yang diperiksa: tanpa galat server dan keadaan konsisten.
                return [$this->race->noServerError($r) && $consistent, $r, 'status '.$row->getAttribute('status')];
            },
            'F2 OVT: dua pengajuan lembur bertumpang tindih' => function () use ($now, $statuses, $one) {
                $w = O::worker();
                $base = ['op' => 'overtime', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => S::day(1)];
                $r = $this->race->run([$base + ['from' => '16:00', 'to' => '18:00'], $base + ['from' => '17:00', 'to' => '19:00']]);
                $count = OvertimeRequest::where('employee_id', $w['employee']->id)->count();

                return [$statuses($r) === $one && $count === 1, $r, "permintaan {$count}"];
            },
            'F2 OVT: dua ekspor payroll bersamaan pada periode yang sama' => function () use ($later, $now) {
                Carbon::setTestNow($now);
                $ids = [];
                $workers = [O::worker(), O::worker(), O::worker()];
                $requests = array_map(fn (array $w) => O::approved($w, 0, '09:00', '12:00'), $workers);
                Carbon::setTestNow($later);

                foreach ($requests as $i => $request) {
                    // Tanpa shift hari itu: realisasi manual berbukti, diverifikasi orang lain.
                    O::realize($request, $workers[$i]['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie()]);
                    O::verify($request);
                    $ids[] = $request->id;
                }

                $base = ['op' => 'ot-export', 'now' => $later, 'delay_after' => 'overtime_requests', 'from' => S::day(0), 'to' => S::day(0)];
                $r = $this->race->run([$base + ['user' => O::payroll()->id], $base + ['user' => O::payroll()->id]]);
                $rows = OvertimeRequest::whereIn('id', $ids)->get();
                $batches = OvertimeExport::whereIn('id', $rows->pluck('export_id')->unique())->get();
                Carbon::setTestNow($now);
                $ok = $rows->every(fn ($row) => $row->export_id !== null && $row->getAttribute('status') === 'exported') && $batches->sum('item_count') === 3 && collect($r)->where('status', 'ok')->count() === 1;

                return [$ok, $r, 'batch '.$batches->count().', item '.$batches->sum('item_count')];
            },
            'F2 ATT: dua clock in bersamaan' => function () use ($now, $statuses, $one) {
                $w = A::worker();
                A::shift($w);
                $base = ['op' => 'clock', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id];
                $r = $this->race->run([$base, $base]);
                $count = AttendanceRecord::where('employee_id', $w['employee']->id)->count();

                return [$statuses($r) === $one && $count === 1, $r, "catatan {$count}"];
            },
            'F2 LEV: menyetujui cuti saat karyawan yang sama mengajukan cuti lain' => function () use ($now, $statuses, $both, $pending) {
                $w = L::worker();
                $type = L::type();
                L::balance($w, $type, 20);
                [$leave, $approval] = $pending($w, $type, 1, 2);
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $now, 'delay_after' => 'leave_requests', 'approval' => $approval->id, 'user' => L::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'leave', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id, 'from' => S::day(8), 'to' => S::day(9)],
                ]);

                return [$statuses($r) === $both, $r, 'status lama '.$leave->fresh()->getAttribute('status')];
            },
            'F2 OVT: menyetujui lembur saat karyawan yang sama mengajukan lembur lain' => function () use ($now, $statuses, $both) {
                $w = O::worker();
                $first = O::request($w, 1);
                $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $first->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $now, 'delay_after' => 'overtime_requests', 'approval' => $approval->id, 'user' => O::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'overtime', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => S::day(3), 'from' => '16:00', 'to' => '18:00'],
                ]);

                return [$statuses($r) === $both, $r, 'status lama '.$first->fresh()->getAttribute('status')];
            },
            'F2 ATT: menyetujui koreksi saat karyawan yang sama mengajukan koreksi lain' => function () use ($statuses, $both) {
                Carbon::setTestNow('2026-11-02 00:30:00');
                $w = A::worker();
                A::shift($w);
                A::shift($w, 1);
                Carbon::setTestNow($later = '2026-11-04 03:00:00');
                app(SubmitAttendanceCorrection::class)->handle($w['user'], ['work_date' => '2026-11-02', 'clock_in' => '08:00', 'clock_out' => '16:00', 'reason' => 'Lupa', 'evidence' => A::selfie('bukti.jpg')], 'prep-'.uniqid());
                $approval = ApprovalRequest::where('transaction_type', 'att.correction')->latest('id')->firstOrFail();
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $later, 'delay_after' => 'attendance_corrections', 'approval' => $approval->id, 'user' => A::reviewer()->id, 'decision' => 'approve'],
                    ['op' => 'att-correction', 'now' => $later, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => '2026-11-03'],
                ]);
                Carbon::setTestNow('2026-11-02 00:30:00');

                return [$statuses($r) === $both, $r, 'persetujuan '.$approval->fresh()->getAttribute('status')];
            },
            'F2 SHF: menyetujui koreksi jadwal saat koreksi lain untuk karyawan yang sama diajukan' => function () use ($statuses, $both) {
                Carbon::setTestNow('2026-11-02 00:30:00');
                $placement = S::placed();
                S::published($placement, 1);
                S::published($placement, 2);
                $night = S::night();
                Carbon::setTestNow($later = '2026-11-07 03:00:00');
                [$first, $second] = ['2026-11-03', '2026-11-04'];
                S::draft($placement, -4, $night);
                S::draft($placement, -3, $night);
                $author = S::admin();
                app(SubmitShiftCorrection::class)->handle($author, ['from' => $first, 'to' => $first, 'employee_id' => $placement->employee_id], 'Koreksi', 'prep-'.uniqid());
                $approval = ApprovalRequest::where('transaction_type', 'shf.correction')->latest('id')->firstOrFail();
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $later, 'delay_after' => 'shift_corrections', 'approval' => $approval->id, 'user' => S::reviewer()->id, 'decision' => 'approve'],
                    ['op' => 'shift-correction', 'now' => $later, 'delay_after' => 'employees', 'user' => $author->id, 'employee' => $placement->employee_id, 'date' => $second],
                ]);
                Carbon::setTestNow('2026-11-02 00:30:00');

                return [$statuses($r) === $both, $r, 'persetujuan '.$approval->fresh()->getAttribute('status')];
            },
            'F2 OVT: menolak lembur saat karyawan yang sama mengajukan lembur lain' => function () use ($now, $statuses, $both) {
                $w = O::worker();
                $first = O::request($w, 1);
                $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $first->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $now, 'delay_after' => 'overtime_requests', 'approval' => $approval->id, 'user' => O::supervisor()->id, 'decision' => 'reject'],
                    ['op' => 'overtime', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => S::day(3), 'from' => '16:00', 'to' => '18:00'],
                ]);

                return [$statuses($r) === $both && $first->fresh()->getAttribute('status') === 'rejected', $r, 'status lama '.$first->fresh()->getAttribute('status')];
            },
            'F2 OVT: menyetujui dua lembur karyawan yang sama bersamaan' => function () use ($now, $statuses, $both) {
                $w = O::worker();
                $items = [O::request($w, 1), O::request($w, 2)];
                $jobs = array_map(fn ($item) => ['op' => 'decide', 'now' => $now, 'delay_after' => 'overtime_requests', 'user' => O::supervisor()->id, 'decision' => 'approve',
                    'approval' => ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $item->id)->sole()->id], $items);
                $r = $this->race->run($jobs);
                $approved = OvertimeRequest::where('employee_id', $w['employee']->id)->where('status', 'approved')->count();

                return [$statuses($r) === $both && $approved === 2, $r, "disetujui {$approved}"];
            },
            'F2 OVT: karyawan menarik lembur saat atasan menyetujuinya' => function () use ($now) {
                $w = O::worker();
                $item = O::request($w, 1);
                $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $item->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'now' => $now, 'delay_after' => 'approval_requests', 'approval' => $approval->id, 'user' => O::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'ot-withdraw', 'now' => $now, 'delay_after' => 'approval_requests', 'user' => $w['user']->id, 'request' => $item->id],
                ]);
                $status = $item->fresh()->getAttribute('status');
                $decisions = ApprovalDecision::where('request_id', $approval->id)->count();
                // Salah satu menang penuh. Bila persetujuan sudah tersimpan sebelum penarikan dibaca, penarikan ditolak karena bukan lagi menunggu.
                $ok = collect($r)->where('status', 'ok')->count() === 1 && in_array($status, ['approved', 'cancelled'], true) && $approval->fresh()->getAttribute('status') === $status;

                return [$ok, $r, "status {$status}, keputusan {$decisions}"];
            },
            'F2 OVT: memverifikasi lembur saat karyawan yang sama mengajukan lembur lain' => function () use ($now, $later, $statuses, $both) {
                Carbon::setTestNow($now);
                $w = O::worker();
                $item = O::approved($w, 0, '09:00', '12:00');
                Carbon::setTestNow($later);
                O::realize($item, $w['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie()]);
                $r = $this->race->run([
                    ['op' => 'ot-verify', 'now' => $later, 'delay_after' => 'employees', 'user' => O::supervisor()->id, 'request' => $item->id, 'version' => RecordVersion::of($item->fresh()->withoutRelations())],
                    ['op' => 'overtime', 'now' => $later, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => S::day(3), 'from' => '16:00', 'to' => '18:00'],
                ]);
                Carbon::setTestNow($now);
                $status = $item->fresh()->getAttribute('status');

                return [$statuses($r) === $both && $status === 'verified', $r, "status lama {$status}"];
            },
            'F2 LINTAS: menyetujui lembur, pengaju lebih dulu mengunci karyawan' => function () use ($now, $statuses, $both) {
                $w = O::worker();
                $first = O::request($w, 1);
                $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $first->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'wait' => 200000, 'now' => $now, 'delay_after' => 'overtime_requests', 'approval' => $approval->id, 'user' => O::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'overtime', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'date' => S::day(3), 'from' => '16:00', 'to' => '18:00'],
                ]);

                return [$statuses($r) === $both, $r, 'status lama '.$first->fresh()->getAttribute('status')];
            },
            'F2 LINTAS: menyetujui cuti, pengaju lebih dulu mengunci karyawan' => function () use ($now, $statuses, $both, $pending) {
                $w = L::worker();
                $type = L::type();
                L::balance($w, $type, 20);
                [$leave, $approval] = $pending($w, $type, 1, 2);
                $r = $this->race->run([
                    ['op' => 'decide', 'wait' => 200000, 'now' => $now, 'delay_after' => 'leave_requests', 'approval' => $approval->id, 'user' => L::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'leave', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id, 'from' => S::day(8), 'to' => S::day(9)],
                ]);

                return [$statuses($r) === $both, $r, 'status lama '.$leave->fresh()->getAttribute('status')];
            },
            'F2 LINTAS: dua karyawan berbeda mengajukan lembur bersamaan' => function () use ($now, $statuses, $both) {
                [$a, $b] = [O::worker(), O::worker()];
                O::request($a, 5);
                O::request($b, 5);
                $job = fn (array $w) => ['op' => 'overtime', 'now' => $now, 'delay_after' => 'overtime_requests', 'user' => $w['user']->id, 'date' => S::day(1), 'from' => '16:00', 'to' => '18:00'];
                $r = $this->race->run([$job($a), $job($b)]);

                return [$statuses($r) === $both, $r, 'lembur '.OvertimeRequest::whereIn('employee_id', [$a['employee']->id, $b['employee']->id])->count()];
            },
            'F2 LINTAS: dua karyawan berbeda mengajukan cuti bersamaan' => function () use ($now, $statuses, $both) {
                $type = L::type();
                [$a, $b] = [L::worker(), L::worker()];
                $jobs = array_map(function (array $w) use ($type, $now) {
                    L::balance($w, $type, 20);
                    L::request($w, $type, 20, 21);

                    return ['op' => 'leave', 'now' => $now, 'delay_after' => 'leave_request_days', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id, 'from' => S::day(1), 'to' => S::day(2)];
                }, [$a, $b]);
                $r = $this->race->run($jobs);

                return [$statuses($r) === $both, $r, 'cuti '.LeaveRequest::whereIn('employee_id', [$a['employee']->id, $b['employee']->id])->count()];
            },
            'F2 LINTAS: menyetujui lembur seorang saat karyawan lain mengajukan' => function () use ($now, $statuses, $both) {
                [$a, $b] = [O::worker(), O::worker()];
                $first = O::request($a, 1);
                O::request($b, 5);
                $approval = ApprovalRequest::where('transaction_type', 'ovt.request')->where('subject_id', $first->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'wait' => 200000, 'now' => $now, 'delay_after' => 'overtime_requests', 'approval' => $approval->id, 'user' => O::supervisor()->id, 'decision' => 'approve'],
                    ['op' => 'overtime', 'now' => $now, 'delay_after' => 'overtime_requests', 'user' => $b['user']->id, 'date' => S::day(1), 'from' => '16:00', 'to' => '18:00'],
                ]);

                return [$statuses($r) === $both, $r, 'status lama '.$first->fresh()->getAttribute('status')];
            },
            'F2 LINTAS: dua karyawan clock in bersamaan' => function () use ($now, $statuses, $both) {
                [$a, $b] = [A::worker(), A::worker()];
                A::shift($a);
                A::shift($b);
                $job = fn (array $w) => ['op' => 'clock', 'now' => $now, 'delay_after' => 'employees', 'user' => $w['user']->id];
                $r = $this->race->run([$job($a), $job($b)]);

                return [$statuses($r) === $both, $r, 'catatan '.AttendanceRecord::whereIn('employee_id', [$a['employee']->id, $b['employee']->id])->count()];
            },
            'F2 LINTAS: dua karyawan mengajukan koreksi absensi bersamaan (tabrakan di mesin approval)' => function () use ($statuses, $both) {
                Carbon::setTestNow('2026-11-02 00:30:00');
                [$a, $b] = [A::worker(), A::worker()];
                A::shift($a);
                A::shift($b);
                Carbon::setTestNow($later = '2026-11-04 03:00:00');
                $job = fn (array $w) => ['op' => 'att-correction', 'now' => $later, 'delay_after' => 'approval_requests', 'user' => $w['user']->id, 'date' => '2026-11-02'];
                // Satu proses saja yang boleh memakai disk palsu pada satu waktu: beri jeda kecil sebelum yang kedua menulis.
                $r = $this->race->run([$job($a), ['wait' => 150000] + $job($b)]);
                Carbon::setTestNow('2026-11-02 00:30:00');

                return [$statuses($r) === $both, $r, 'koreksi dua karyawan'];
            },
            'F2 LINTAS: dua karyawan mengajukan lembur bersamaan (tabrakan di mesin approval)' => function () use ($now, $statuses, $both) {
                [$a, $b] = [O::worker(), O::worker()];
                $job = fn (array $w) => ['op' => 'overtime', 'now' => $now, 'delay_after' => 'approval_requests', 'user' => $w['user']->id, 'date' => S::day(1), 'from' => '16:00', 'to' => '18:00'];
                $r = $this->race->run([$job($a), $job($b)]);

                return [$statuses($r) === $both, $r, 'dua pengajuan'];
            },
            'F2 LINTAS: dua karyawan mengajukan cuti bersamaan (tabrakan di mesin approval)' => function () use ($now, $statuses, $both) {
                $type = L::type();
                $jobs = array_map(function (array $w) use ($type, $now) {
                    L::balance($w, $type, 20);

                    return ['op' => 'leave', 'now' => $now, 'delay_after' => 'approval_requests', 'user' => $w['user']->id, 'employee' => $w['employee']->id, 'type' => $type->id, 'from' => S::day(1), 'to' => S::day(2)];
                }, [L::worker(), L::worker()]);
                $r = $this->race->run($jobs);

                return [$statuses($r) === $both, $r, 'dua pengajuan'];
            },
        ];
    }
}
