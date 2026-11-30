<?php

use App\Modules\Leave\Actions\CancelLeaveRequest;
use App\Modules\Leave\Actions\SubmitLeaveRequest;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveRequestDay;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures;
use Tests\Support\LeaveFixtures as F;
use Tests\Support\OrgFixtures;
use Tests\Support\ShiftFixtures as S;

/*
| LEV-002 pengajuan (cek saldo dan jadwal, cegah tumpang tindih), LEV-003 persetujuan (saldo berubah sekali), WF-LEV, EX-LEV, UAT-LEV:
| dua pengajuan bersamaan tidak membuat saldo negatif. Hari dihitung: tanggal dalam rentang kecuali libur terjadwal dan tanggal libur kalender.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
    $this->type = F::type();
    $this->balance = F::balance($this->me, $this->type, 10);
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function levErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function levCancel($actor, LeaveRequest $request, string $reason = 'Batal'): ?LeaveRequest
{
    return app(CancelLeaveRequest::class)->handle($actor, $request->fresh(), $reason, 'lc-'.uniqid());
}

it('counts the dates in range except scheduled days off and holidays', function () {
    S::published($this->me['placement'], 1, null, ['kind' => 'off']);
    app(SaveCalendarException::class)->handle(S::admin(), null, ['date' => S::day(2), 'name' => 'Libur'], 'h1');
    app(SaveCalendarException::class)->handle(S::admin(), null, ['date' => S::day(3), 'site_id' => AssignmentFixtures::slot()['site']->id, 'name' => 'Libur site lain'], 'h2');

    $request = F::request($this->me, $this->type, 0, 6);

    expect($request->days)->toBe(5)->and($request->dates()->orderBy('date')->get()->map(fn ($d) => $d->date->toDateString())->all())->toBe([S::day(0), S::day(3), S::day(4), S::day(5), S::day(6)]);
});

it('refuses a range with nothing to count', function () {
    S::published($this->me['placement'], 1, null, ['kind' => 'off']);

    expect(levErrors(fn () => F::request($this->me, $this->type, 1, 1)))->toHaveKey('start_date');
});

it('reserves the balance on submit, uses it on approval, once', function () {
    $request = F::request($this->me, $this->type, 1, 3, [], null, 'same');

    expect($request->status())->toBe('in_review')->and(F::summary($this->balance))->toBe(['entitled' => 10, 'reserved' => 3, 'used' => 0, 'available' => 7])
        ->and(F::request($this->me, $this->type, 1, 3, [], null, 'same'))->toBeNull()->and(LeaveRequest::count())->toBe(1);

    $boss = F::supervisor();
    F::decide($request, 'approve', $boss);

    expect($request->fresh()->status())->toBe('approved')->and($request->fresh()->approved_by)->toBe($boss->id)->and(F::summary($this->balance))->toBe(['entitled' => 10, 'reserved' => 0, 'used' => 3, 'available' => 7])
        ->and(fn () => F::decide($request, 'approve'))->toThrow(Exception::class)->and(F::summary($this->balance)['used'])->toBe(3)
        ->and(AuditLog::where('action', 'leave.request.approved')->sole()->critical)->toBeTrue();
});

it('never lets two requests drive the balance negative (UAT-LEV)', function () {
    $other = F::balance(F::worker(), $this->type, 3); // saldo orang lain tidak ikut terpakai
    F::request($this->me, $this->type, 1, 6);

    expect(levErrors(fn () => F::request($this->me, $this->type, 10, 14)))->toHaveKey('leave_type_id')->and(F::summary($this->balance)['available'])->toBe(4)
        ->and(F::request($this->me, $this->type, 10, 13)->days)->toBe(4)->and(F::summary($this->balance)['available'])->toBe(0)->and(F::summary($other)['available'])->toBe(3);
});

it('blocks overlapping leave and days already worked', function () {
    F::request($this->me, $this->type, 3, 4);
    expect(levErrors(fn () => F::request($this->me, $this->type, 4, 5)))->toHaveKey('start_date')->and(F::summary($this->balance)['reserved'])->toBe(2);

    AttendanceFixtures::shift($this->me, 0);
    AttendanceFixtures::clock($this->me);
    expect(levErrors(fn () => F::request($this->me, $this->type, 0, 0)))->toHaveKey('start_date')->and(LeaveRequest::count())->toBe(1);
});

it('gives the balance back on rejection, keeping the reason for the applicant', function () {
    $request = F::request($this->me, $this->type, 1, 2);
    F::decide($request, 'reject');

    expect($request->fresh()->status())->toBe('rejected')->and($request->fresh()->decision_note)->toBe('Catatan keputusan')->and(F::summary($this->balance)['available'])->toBe(10)
        ->and(LeaveRequestDay::whereNotNull('active_key')->count())->toBe(0)->and(F::request($this->me, $this->type, 1, 2)->status())->toBe('in_review');
});

it('lets a returned request be fixed and sent again', function () {
    $request = F::request($this->me, $this->type, 1, 3);
    F::decide($request, 'return');
    expect($request->fresh()->status())->toBe('returned')->and(F::summary($this->balance)['reserved'])->toBe(0);

    $again = app(SubmitLeaveRequest::class)->handle($this->me['user'], $request->fresh(), ['employee_id' => $this->me['employee']->id, 'leave_type_id' => $this->type->id, 'start_date' => S::day(1), 'end_date' => S::day(2), 'reason' => 'Diperbaiki'], 'r2');

    expect($again->id)->toBe($request->id)->and($again->status())->toBe('in_review')->and($again->days)->toBe(2)->and($again->version)->toBe(2)
        ->and(F::summary($this->balance)['reserved'])->toBe(2)->and(LeaveRequestDay::count())->toBe(5)->and(LeaveRequestDay::whereNotNull('active_key')->count())->toBe(2);
});

it('lets the requester withdraw a pending request', function () {
    $request = F::request($this->me, $this->type, 1, 2);

    expect(fn () => levCancel(F::viewer(), $request))->toThrow(AuthorizationException::class)->and(levErrors(fn () => levCancel($this->me['user'], $request, ' ')))->not->toBeEmpty();
    levCancel($this->me['user'], $request);

    expect($request->fresh()->status())->toBe('cancelled')->and(F::summary($this->balance)['available'])->toBe(10);
});

it('reverses an approved leave only through a reviewer other than its owner', function () {
    $request = F::request($this->me, $this->type, 1, 2);
    F::decide($request);
    $boss = F::supervisor();

    expect(fn () => levCancel($this->me['user'], $request))->toThrow(AuthorizationException::class)->and(fn () => levCancel(F::hr(), $request))->toThrow(AuthorizationException::class);
    levCancel($boss, $request, 'Dipanggil bekerja');

    expect($request->fresh()->status())->toBe('cancelled')->and($request->fresh()->cancelled_by)->toBe($boss->id)->and($request->fresh()->cancel_reason)->toBe('Dipanggil bekerja')
        ->and(F::summary($this->balance))->toBe(['entitled' => 10, 'reserved' => 0, 'used' => 0, 'available' => 10])->and(AuditLog::where('action', 'leave.request.reversed')->sole()->critical)->toBeTrue()
        ->and(F::request($this->me, $this->type, 1, 2)->status())->toBe('in_review')->and(levErrors(fn () => levCancel($boss, $request)))->not->toBeEmpty();
});

it('never approves or reverses ones own leave', function () {
    $boss = F::supervisor();
    $this->me['employee']->update(['user_id' => $boss->id]);
    $request = F::request($this->me, $this->type, 1, 2, [], F::hr());

    expect(fn () => F::decide($request, 'approve', $boss))->toThrow(ValidationException::class)->and($request->fresh()->status())->toBe('in_review');
    F::decide($request);
    expect(fn () => levCancel($boss, $request))->toThrow(AuthorizationException::class);

    $admin = OrgFixtures::user(['LEV.view', 'LEV.create', 'LEV.review']);
    $mine = F::request($this->me, $this->type, 5, 5, [], $admin);
    expect(fn () => F::decide($mine, 'approve', $admin))->toThrow(SelfApprovalException::class);
});

it('validates the request', function () {
    $bad = fn (array $data, int $from = 1, int $to = 2) => levErrors(fn () => F::request($this->me, $this->type, $from, $to, $data));

    expect($bad(['reason' => ' ']))->toHaveKey('reason')->and($bad(['start_date' => 'besok']))->toHaveKey('start_date')->and($bad([], 3, 2))->toHaveKey('end_date')
        ->and($bad([], 1, 90))->toHaveKey('end_date')->and($bad(['leave_type_id' => 999999]))->toHaveKey('leave_type_id')
        ->and($bad(['start_date' => '2026-12-30', 'end_date' => '2027-01-02']))->toHaveKey('leave_type_id') // melewati periode saldo
        ->and($bad([], -1, 1))->toHaveKey('start_date')->and(LeaveRequest::count())->toBe(0);

    $this->me['employee']->update(['status' => 'inactive']);
    expect($bad([]))->toHaveKey('employee_id');
});

it('lets HR record past leave for someone, and only HR', function () {
    Carbon::setTestNow('2026-11-05 00:30:00');
    $someone = F::worker();

    expect(levErrors(fn () => F::request($this->me, $this->type, -2, -1)))->toHaveKey('start_date')->and(F::request($this->me, $this->type, -2, -1, [], F::hr())->days)->toBe(2)
        ->and(fn () => F::request($this->me, $this->type, 3, 3, [], $someone['user']))->toThrow(AuthorizationException::class)
        ->and(fn () => F::request($this->me, $this->type, 3, 3, [], F::supervisor()))->toThrow(AuthorizationException::class)
        ->and(fn () => F::request($this->me, $this->type, 3, 3, [], F::hr([['site', $this->me['placement']->site_id + 99]])))->toThrow(AuthorizationException::class);
});

it('requires an attachment where the type says so, and skips balances where it does not use them', function () {
    $sick = F::type(['uses_balance' => false, 'requires_attachment' => true]);

    expect(levErrors(fn () => F::request($this->me, $sick)))->toHaveKey('attachment');
    $request = F::request($this->me, $sick, 1, 2, ['attachment' => AttendanceFixtures::selfie('surat.jpg')]);

    Storage::disk('leave')->assertExists($request->attachment_path);
    expect($request->balance_id)->toBeNull();
    F::decide($request);
    expect($request->fresh()->status())->toBe('approved')->and(F::summary($this->balance)['available'])->toBe(10);
});

it('lets only a reviewer within scope decide', function () {
    $request = F::request($this->me, $this->type, 1, 2);
    $site = $this->me['placement']->site_id;

    expect(fn () => F::decide($request, 'approve', F::supervisor([['site', $site + 99]])))->toThrow(Exception::class)->and(fn () => F::decide($request, 'approve', F::hr()))->toThrow(Exception::class);
    F::decide($request, 'approve', F::supervisor([['site', $site]]));
    expect($request->fresh()->status())->toBe('approved');
});
