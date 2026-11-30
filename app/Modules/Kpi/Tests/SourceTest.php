<?php

use App\Modules\Attendance\Models\AttendanceRecord;
use Illuminate\Support\Carbon;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\FormFixtures;
use Tests\Support\KpiFixtures as K;
use Tests\Support\LeaveFixtures as L;
use Tests\Support\WorkFixtures as W;

/* KPI-003 data otomatis dari laporan dan absensi yang tervalidasi; data hilang ditandai, bukan nol. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    K::boot();
    $this->me = K::worker();
});

afterEach(fn () => Carbon::setTestNow());

/** Template KPI berisi jumlah, total, dan rata-rata dari formulir laporan yang ditugaskan ke proyek karyawan. */
function kpiReportSetup(array $me): array
{
    $form = W::template();
    FormFixtures::assign($form, 'project', $me['slot']['project']->id);
    $template = K::template([
        ['weight' => '40', 'source' => 'report_count', 'form_field' => (string) $form->id],
        ['weight' => '30', 'source' => 'report_sum', 'form_field' => $form->id.':penjualan'],
        ['weight' => '30', 'source' => 'report_avg', 'form_field' => $form->id.':penjualan'],
    ]);

    return [K::assign($me, $template, [2, 40, 20]), $me + ['template' => $form]];
}

function kpiReport(array $worker, string $day, string $sales): mixed
{
    Carbon::setTestNow($day.' 00:30:00');
    $report = W::save($worker, ['catatan' => 'x', 'penjualan' => $sales])['report'];
    W::photos($worker, $report, [W::photo(40), W::photo(41)]);

    return W::submit($worker, $report);
}

function kpiLines($assessment): array
{
    return K::calculate($assessment)->lines;
}

it('marks missing reports as not available instead of zero', function () {
    [$assessment] = kpiReportSetup($this->me);
    K::closePeriod();
    $result = K::calculate($assessment);

    expect(array_column($result->lines, 'actual'))->toBe([null, null, null])->and(array_column($result->lines, 'reason'))->toBe(['no_data', 'no_data', 'no_data'])
        ->and(array_column($result->lines, 'score'))->toBe([null, null, null])->and($result->total)->toBeNull();
});

it('uses approved reports only, and waits while any report is undecided', function () {
    [$assessment, $worker] = kpiReportSetup($this->me);
    $one = kpiReport($worker, '2026-11-02', '10');
    $two = kpiReport($worker, '2026-11-03', '30');
    $three = kpiReport($worker, '2026-11-04', '500');
    W::review($one);
    W::review($two);
    K::closePeriod();

    expect(array_column(kpiLines($assessment), 'reason'))->toBe(['source_pending', 'source_pending', 'source_pending']);
    W::review($three, 'reject');
    $result = K::calculate($assessment);

    expect(array_map('floatval', array_column($result->lines, 'actual')))->toBe([2.0, 40.0, 20.0])->and($result->total)->toBe(100.0)
        ->and($result->lines[1]['detail']['values'])->toHaveCount(2)->and($result->lines[1]['detail']['approved'])->toBe(2);
});

it('computes attendance and on-time rates, leaving approved leave out', function () {
    $template = K::template([['weight' => '50', 'source' => 'attendance_rate'], ['weight' => '50', 'source' => 'ontime_rate']]);
    $assessment = K::assign($this->me, $template, [100, 100]);

    foreach ([0, 1, 2, 3] as $day) {
        A::shift($this->me, $day);
    }

    A::clock($this->me); // 07.30: tepat waktu
    Carbon::setTestNow('2026-11-02 09:05:00');
    A::clock($this->me, 'out');
    Carbon::setTestNow('2026-11-03 01:30:00'); // 08.30: terlambat
    A::clock($this->me);
    Carbon::setTestNow('2026-11-03 09:05:00');
    A::clock($this->me, 'out');
    AttendanceRecord::query()->update(['needs_review' => false]);
    Carbon::setTestNow('2026-11-02 00:30:00');
    $type = L::type(['uses_balance' => false]);
    $leave = L::request($this->me, $type, 3, 3);
    K::closePeriod();

    expect(kpiLines($assessment)[0]['reason'])->toBe('source_pending'); // cuti masih diajukan
    L::decide($leave);
    [$attendance, $ontime] = kpiLines($assessment);

    // Hari 1 tepat waktu, hari 2 terlambat, hari 3 tanpa catatan, hari 4 cuti.
    expect($attendance['actual'])->toEqual(66.6667)->and($ontime['actual'])->toEqual(50)
        ->and($attendance['detail'])->toBe(['present' => 1, 'late' => 1, 'absent' => 1, 'pending' => 0]);
});

it('waits for attendance that still needs a review, and reports no data without any schedule', function () {
    $template = K::template([['source' => 'attendance_rate']]);
    $assessment = K::assign($this->me, $template);
    K::closePeriod();
    expect(kpiLines($assessment)[0])->toMatchArray(['actual' => null, 'reason' => 'no_data', 'score' => null]);

    Carbon::setTestNow('2026-11-02 00:30:00');
    A::shift($this->me, 0);
    A::clock($this->me); // belum clock out
    K::closePeriod();
    expect(kpiLines($assessment)[0]['reason'])->toBe('source_pending');

    AttendanceRecord::query()->update(['state' => 'rejected', 'needs_review' => false]);
    expect(kpiLines($assessment)[0])->toMatchArray(['actual' => 0.0, 'reason' => null, 'score' => 0.0]); // hadir 0 dari 1 hari: data ada
});
