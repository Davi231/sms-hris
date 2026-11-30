<?php

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Overtime\Actions\VerifyOvertime;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OvertimeFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| OVT-003 realisasi terpisah dari rencana dan verifikasi. Jam aktual diambil dari absensi (di luar jam shift); tanpa absensi yang mencakupnya,
| diisi sendiri dengan bukti. Yang dihitung sebatas rencana; kelebihan hanya masuk bila pemeriksa menambahkannya dengan alasan (EX-OVT).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function realErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('takes actual hours from attendance, counting within the plan and outside the shift', function () {
    $request = F::approved($this->me);
    F::workday($this->me, '19:00'); // 07.30 - 19.00

    $row = F::realize($request, $this->me['user'], ['start_time' => '16:00', 'end_time' => '23:00']); // isian manual diabaikan

    expect($row->getAttribute('status'))->toBe('realized')->and($row->actual_source)->toBe('attendance')->and($row->counted_minutes)->toBe(120)->and($row->excess_minutes)->toBe(60)
        ->and($row->actual_start->toDateTimeString())->toBe('2026-11-02 00:30:00')->and($row->actual_end->toDateTimeString())->toBe('2026-11-02 12:00:00')
        ->and($row->planned_minutes)->toBe(120)->and($row->differsFromPlan())->toBeTrue();
});

it('counts less than planned when the person left early, and flags the difference', function () {
    $request = F::approved($this->me);
    F::workday($this->me, '17:00');
    $row = F::realize($request, $this->me['user']);

    expect($row->counted_minutes)->toBe(60)->and($row->excess_minutes)->toBe(0)->and($row->differsFromPlan())->toBeTrue();
});

it('never counts shift hours twice when the plan overlaps the shift', function () {
    A::shift($this->me);
    $request = F::approved($this->me, 0, '15:00', '18:00');
    A::clock($this->me);
    Carbon::setTestNow('2026-11-02 11:00:00');
    A::clock($this->me, 'out');

    expect(F::realize($request, $this->me['user'])->counted_minutes)->toBe(120);
});

it('asks for manual hours with evidence when attendance does not cover the overtime', function () {
    S::published($this->me['placement'], 0, null, ['kind' => 'off']);
    $request = F::approved($this->me, 0, '09:00', '12:00');
    expect(realErrors(fn () => F::realize($request, $this->me['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie()])))->toHaveKey('end_time'); // belum terjadi

    Carbon::setTestNow('2026-11-02 08:00:00');
    expect(realErrors(fn () => F::realize($request, $this->me['user'])))->toHaveKey('start_time')
        ->and(realErrors(fn () => F::realize($request, $this->me['user'], ['start_time' => '09:00', 'end_time' => '12:30'])))->toHaveKey('evidence');

    $row = F::realize($request, $this->me['user'], ['start_time' => '09:00', 'end_time' => '12:30', 'evidence' => A::selfie('bukti.jpg'), 'note' => 'Tanpa jadwal']);
    Storage::disk('overtime')->assertExists($row->evidence_path);
    expect($row->actual_source)->toBe('manual')->and($row->counted_minutes)->toBe(180)->and($row->excess_minutes)->toBe(30)->and($row->realization_note)->toBe('Tanpa jadwal');
});

it('realises only an approved request, by its owner or a reviewer, and may be redone before verification', function () {
    $pending = F::request($this->me, 0, '16:00', '18:00');
    F::workday($this->me);
    expect(realErrors(fn () => F::realize($pending, $this->me['user'])))->toHaveKey('request');
    F::decide($pending);

    $other = F::worker();
    expect(fn () => F::realize($pending, $other['user']))->toThrow(AuthorizationException::class)->and(fn () => F::realize($pending, F::viewer()))->toThrow(AuthorizationException::class)
        ->and(F::realize($pending, F::supervisor())->getAttribute('status'))->toBe('realized')->and(F::realize($pending, $this->me['user'])->getAttribute('status'))->toBe('realized');
    F::verify($pending);
    expect(realErrors(fn () => F::realize($pending, $this->me['user'])))->toHaveKey('request');
});

describe('verification', function () {
    beforeEach(function () {
        $this->request = F::approved($this->me);
        F::workday($this->me, '19:00');
        F::realize($this->request, $this->me['user']);
    });

    it('verifies within the plan by default, and adds excess only with a reason', function () {
        expect(realErrors(fn () => F::verify($this->request, null, 'verify', 30)))->toHaveKey('note')
            ->and(realErrors(fn () => F::verify($this->request, null, 'verify', 90, 'x')))->toHaveKey('extra_minutes')
            ->and(realErrors(fn () => F::verify($this->request, null, 'verify', -5, 'x')))->toHaveKey('extra_minutes');

        $boss = F::supervisor();
        $row = F::verify($this->request, $boss, 'verify', 30, 'Diperintahkan atasan');

        expect($row->getAttribute('status'))->toBe('verified')->and($row->verified_minutes)->toBe(150)->and($row->counted_minutes)->toBe(120)->and($row->verified_by)->toBe($boss->id)
            ->and(AuditLog::where('action', 'overtime.verified')->sole()->critical)->toBeTrue()
            ->and(realErrors(fn () => F::verify($this->request)))->toHaveKey('request');
    });

    it('can decline a realisation with a reason, which never reaches payroll', function () {
        expect(realErrors(fn () => F::verify($this->request, null, 'decline')))->toHaveKey('note');
        $row = F::verify($this->request, null, 'decline', 0, 'Tidak diminta');

        expect($row->getAttribute('status'))->toBe('declined')->and($row->verified_minutes)->toBe(0);
    });

    it('is done by a reviewer in scope who is not the owner, on the latest version', function () {
        $site = $this->me['placement']->site_id;
        F::realize($this->request, F::supervisor());

        expect(fn () => F::verify($this->request, F::viewer()))->toThrow(AuthorizationException::class)->and(fn () => F::verify($this->request, F::supervisor([['site', $site + 99]])))->toThrow(AuthorizationException::class);
        $boss = F::supervisor();
        $this->me['employee']->update(['user_id' => $boss->id]);
        expect(realErrors(fn () => F::verify($this->request, $boss)))->toHaveKey('request')->and($this->request->fresh()->getAttribute('status'))->toBe('realized')
            ->and(realErrors(fn () => app(VerifyOvertime::class)->handle(F::supervisor(), $this->request->fresh(), 'verify', 0, null, 'k', str_repeat('a', 64))))->toHaveKey('version');
    });
});

it('tells the verifier when a manual entry contradicts that day attendance', function () {
    F::workday($this->me, '16:00'); // pulang sebelum lembur
    Carbon::setTestNow('2026-11-02 13:00:00'); // 20.00 WIB: diajukan sesudah mulai
    $request = F::approved($this->me, 0, '17:00', '19:00');

    $row = F::realize($request, $this->me['user'], ['start_time' => '17:00', 'end_time' => '19:00', 'evidence' => A::selfie('bukti.jpg')]);

    expect($row->actual_source)->toBe('manual')->and($row->flags)->toContain('attendance_not_covering')->and($row->flags)->toContain('late_submission');
});

it('does not raise that flag on a day without attendance', function () {
    S::published($this->me['placement'], 0, null, ['kind' => 'off']);
    $request = F::approved($this->me, 0, '09:00', '12:00');
    Carbon::setTestNow('2026-11-02 08:00:00');
    $row = F::realize($request, $this->me['user'], ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg')]);

    expect($row->flags)->not->toContain('attendance_not_covering');
});

it('keeps a trace of the shift versions used to compute the hours', function () {
    $request = F::approved($this->me);
    F::workday($this->me, '19:00');
    F::realize($request, $this->me['user']);

    expect(AuditLog::where('action', 'overtime.realized')->sole()->metadata['shift_entry_ids'])->toBe([AttendanceRecord::sole()->shift_entry_id]);
});

it('does not let whoever typed the manual hours verify them, though they may decline', function () {
    S::published($this->me['placement'], 0, null, ['kind' => 'off']);
    $request = F::approved($this->me, 0, '09:00', '12:00');
    Carbon::setTestNow('2026-11-02 08:00:00');
    $typist = F::supervisor();
    F::realize($request, $typist, ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg')]);

    expect(realErrors(fn () => F::verify($request, $typist)))->toHaveKey('request')->and($request->fresh()->getAttribute('status'))->toBe('realized')
        ->and(F::verify($request, F::supervisor())->getAttribute('status'))->toBe('verified');

    $other = F::approved(F::worker(), 0, '09:00', '12:00');
    F::realize($other, $typist, ['start_time' => '09:00', 'end_time' => '12:00', 'evidence' => A::selfie('bukti.jpg')]);
    expect(F::verify($other, $typist, 'decline', 0, 'Salah isi')->getAttribute('status'))->toBe('declined');
});
