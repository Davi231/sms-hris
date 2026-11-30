<?php

use App\Modules\Overtime\Actions\CancelOvertime;
use App\Modules\Overtime\Actions\SubmitOvertime;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures;
use Tests\Support\OvertimeFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| OVT-001 pengajuan (waktu dan alasan) dan OVT-002 validasi: tandai tumpang tindih dengan jadwal, cegah bentrok dengan cuti dan lembur lain,
| persetujuan orang kedua. Pengajuan boleh paling lambat 3 hari setelah tanggalnya (keputusan pemilik proyek 2026-11-29).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function ovtErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('stores the plan in absolute time, apart from any realisation, once', function () {
    $request = F::request($this->me, 0, '16:00', '18:30', [], 'same');

    expect($request->status())->toBe('in_review')->and($request->planned_minutes)->toBe(150)->and($request->planned_start->toDateTimeString())->toBe('2026-11-02 09:00:00')
        ->and($request->planned_end->toDateTimeString())->toBe('2026-11-02 11:30:00')->and($request->actual_start)->toBeNull()->and($request->counted_minutes)->toBeNull()
        ->and($request->flags)->toBe([])->and(F::request($this->me, 0, '16:00', '18:30', [], 'same'))->toBeNull()->and(OvertimeRequest::count())->toBe(1)
        ->and(AuditLog::where('action', 'overtime.request.submitted')->sole()->critical)->toBeTrue();
});

it('rolls an end time past midnight to the next day', function () {
    $request = F::request($this->me, 0, '22:00', '01:00');

    expect($request->planned_minutes)->toBe(180)->and($request->planned_end->toDateTimeString())->toBe('2026-11-02 18:00:00')->and($request->work_date->toDateString())->toBe('2026-11-02');
});

it('flags overlap with the published shift without blocking it', function () {
    A::shift($this->me);

    expect(F::request($this->me, 0, '15:00', '18:00')->flags)->toBe(['overlaps_shift']);
});

it('blocks overlapping overtime and approved leave days', function () {
    F::request($this->me, 0, '16:00', '18:00');
    expect(ovtErrors(fn () => F::request($this->me, 0, '17:00', '19:00')))->toHaveKey('start_time')->and(F::request($this->me, 0, '18:00', '19:00')->status())->toBe('in_review');

    $type = LeaveFixtures::type();
    LeaveFixtures::balance($this->me, $type);
    LeaveFixtures::decide(LeaveFixtures::request($this->me, $type, 1, 1));
    expect(ovtErrors(fn () => F::request($this->me, 1)))->toHaveKey('work_date')->and(OvertimeRequest::count())->toBe(2);
});

it('accepts a request up to the allowed days after the date, and marks it late', function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    $me = F::worker();
    Carbon::setTestNow('2026-11-05 03:00:00');

    expect(F::request($me, -3)->flags)->toBe(['late_submission'])->and(ovtErrors(fn () => F::request($me, -4)))->toHaveKey('work_date');
    A::parameter('ovt.backdate_max_days', 0);
    expect(ovtErrors(fn () => F::request($me, -1)))->toHaveKey('work_date');
});

it('validates the request', function () {
    $bad = fn (array $data) => ovtErrors(fn () => F::request($this->me, 0, '16:00', '18:00', $data));

    expect($bad(['work_date' => 'besok']))->toHaveKey('work_date')->and($bad(['start_time' => '25:00']))->toHaveKey('start_time')->and($bad(['end_time' => '']))->toHaveKey('end_time')
        ->and($bad(['end_time' => '16:00']))->toHaveKey('end_time')->and($bad(['reason' => ' ']))->toHaveKey('reason');
    A::parameter('ovt.max_minutes_per_request', 60);
    expect($bad([]))->toHaveKey('end_time')->and(OvertimeRequest::count())->toBe(0);

    $this->me['employee']->update(['status' => 'inactive']);
    expect($bad(['end_time' => '16:30']))->toHaveKey('employee_id');
});

it('lets staff request only for themselves', function () {
    $other = F::worker();

    expect(fn () => app(SubmitOvertime::class)->handle($other['user'], null, ['employee_id' => $this->me['employee']->id, 'work_date' => S::day(), 'start_time' => '16:00', 'end_time' => '18:00', 'reason' => 'x'], 'k'))
        ->not->toThrow(Exception::class);
    expect(OvertimeRequest::sole()->employee_id)->toBe($other['employee']->id) // employee_id dari isian diabaikan
        ->and(fn () => app(SubmitOvertime::class)->handle(F::supervisor(), null, ['work_date' => S::day(), 'start_time' => '16:00', 'end_time' => '18:00', 'reason' => 'x'], 'k2'))->toThrow(AuthorizationException::class);
});

it('needs a second person with review permission in scope', function () {
    $request = F::request($this->me);
    $site = $this->me['placement']->site_id;

    expect(fn () => F::decide($request, 'approve', F::viewer()))->toThrow(Exception::class)->and(fn () => F::decide($request, 'approve', F::supervisor([['site', $site + 99]])))->toThrow(Exception::class);
    $boss = F::supervisor([['site', $site]]);
    F::decide($request, 'approve', $boss);
    expect($request->fresh()->getAttribute('status'))->toBe('approved')->and($request->fresh()->approved_by)->toBe($boss->id);

    $own = F::supervisor();
    $me = F::worker();
    $me['employee']->update(['user_id' => $own->id]);
    $mine = F::request($this->me, 1);
    $mine->update(['employee_id' => $me['employee']->id]);
    expect(fn () => F::decide($mine, 'approve', $own))->toThrow(ValidationException::class);

    expect(fn () => F::decide(F::request($this->me, 2), 'approve', $this->me['user']))->toThrow(Exception::class);
});

it('keeps the decision note, allows fixing a returned request, and withdrawing or reversing', function () {
    $request = F::request($this->me);
    F::decide($request, 'return');
    expect($request->fresh()->status())->toBe('returned')->and($request->fresh()->decision_note)->toBe('Catatan keputusan');

    $again = app(SubmitOvertime::class)->handle($this->me['user'], $request->fresh(), ['work_date' => S::day(), 'start_time' => '16:00', 'end_time' => '17:00', 'reason' => 'Diperbaiki'], 'r2');
    expect($again->id)->toBe($request->id)->and($again->planned_minutes)->toBe(60)->and($again->version)->toBe(2);

    $cancel = fn ($actor, OvertimeRequest $r, string $why = 'Batal') => app(CancelOvertime::class)->handle($actor, $r->fresh(), $why, 'c-'.uniqid());
    $cancel($this->me['user'], $again);
    expect($again->fresh()->status())->toBe('cancelled');

    $approved = F::approved($this->me);
    expect(fn () => $cancel($this->me['user'], $approved))->toThrow(AuthorizationException::class)->and(ovtErrors(fn () => $cancel(F::supervisor(), $approved, ' ')))->not->toBeEmpty();
    $cancel(F::supervisor(), $approved);
    expect($approved->fresh()->getAttribute('status'))->toBe('cancelled')->and(AuditLog::where('action', 'overtime.request.reversed')->count())->toBe(1)
        ->and(F::request($this->me)->status())->toBe('in_review');
});
