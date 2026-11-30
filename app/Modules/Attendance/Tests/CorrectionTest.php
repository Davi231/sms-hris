<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Attendance\Actions\ReviewAttendance;
use App\Modules\Attendance\Actions\SubmitAttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as F;
use Tests\Support\OrgFixtures;
use Tests\Support\ShiftFixtures as S;

/*
| Tinjauan atasan (WF-ATT Complete → Validated) dan ATT-003 koreksi: alasan + bukti, berubah hanya setelah disetujui orang kedua; bukti asli
| tetap tersimpan; absensi tetap terikat pada shift terbit.
*/

beforeEach(function () {
    Carbon::setTestNow(F::NOW);
    F::boot();
    $this->me = F::worker();
    F::shift($this->me);
});

afterEach(fn () => Carbon::setTestNow());

function attDay(array $worker, array $in = [], bool $out = true): AttendanceRecord
{
    $row = F::clock($worker, 'in', $in);

    if ($out) {
        Carbon::setTestNow('2026-11-02 09:00:00');
        $row = F::clock($worker, 'out');
    }

    return $row;
}

function attReview(User $actor, array $rows, string $decision = 'validate', ?string $note = null): ?int
{
    return app(ReviewAttendance::class)->handle($actor, collect($rows)->mapWithKeys(fn (AttendanceRecord $r) => [$r->id => RecordVersion::of($r->fresh())])->all(), $decision, $note, 'rv-'.uniqid());
}

function attCorrect(User $actor, array $data = [], ?string $key = null): ?AttendanceCorrection
{
    return app(SubmitAttendanceCorrection::class)->handle($actor, $data + ['work_date' => '2026-11-02', 'clock_in' => '08:00', 'clock_out' => '16:00', 'reason' => 'Lupa clock', 'evidence' => F::selfie('bukti.jpg')], $key ?? 'co-'.uniqid());
}

function attDecide(string $decision = 'approve', ?User $who = null): void
{
    app(ApprovalEngine::class)->decide(ApprovalRequest::where('transaction_type', 'att.correction')->latest('id')->firstOrFail(), $who ?? F::reviewer(), $decision, 'Catatan', 'a-'.uniqid());
}

describe('review', function () {
    it('validates complete records, clearing the review flag, once', function () {
        $row = attDay($this->me, F::OUTSIDE);
        $boss = F::reviewer();

        expect(attReview($boss, [$row]))->toBe(1)->and($row->fresh()->state)->toBe('validated')->and($row->fresh()->needs_review)->toBeFalse()->and($row->fresh()->reviewed_by)->toBe($boss->id)
            ->and($row->fresh()->exceptions)->toBe(['outside_radius'])->and(AuditLog::where('action', 'attendance.validated')->sole()->critical)->toBeTrue()
            ->and(fn () => attReview($boss, [$row]))->toThrow(ValidationException::class);
    });

    it('does not validate an unfinished record, but can reject it with a note', function () {
        $row = attDay($this->me, [], false);
        $boss = F::reviewer();

        expect(fn () => attReview($boss, [$row]))->toThrow(ValidationException::class)->and(fn () => attReview($boss, [$row], 'reject', ' '))->toThrow(ValidationException::class);
        attReview($boss, [$row], 'reject', 'Tidak di lokasi');
        expect($row->fresh()->state)->toBe('rejected')->and($row->fresh()->review_note)->toBe('Tidak di lokasi');
    });

    it('is all or nothing, refuses stale versions, own records, other scopes, and missing permission', function () {
        $done = attDay($this->me);
        Carbon::setTestNow(F::NOW);
        $other = F::worker();
        F::shift($other);
        $open = F::clock($other);
        $boss = F::reviewer();

        expect(fn () => attReview($boss, [$done, $open]))->toThrow(ValidationException::class)->and($done->fresh()->state)->toBe('complete')
            ->and(fn () => app(ReviewAttendance::class)->handle($boss, [$done->id => str_repeat('a', 64)], 'validate', null, 'k'))->toThrow(ValidationException::class)
            ->and(fn () => attReview(F::viewer(), [$done]))->toThrow(AuthorizationException::class)
            ->and(fn () => attReview(F::reviewer([['site', $done->site_id + 99]]), [$done]))->toThrow(AuthorizationException::class);

        $this->me['employee']->update(['user_id' => $boss->id]);
        expect(fn () => attReview($boss, [$done]))->toThrow(ValidationException::class)->and($done->fresh()->state)->toBe('complete');
    });
});

describe('correction', function () {
    beforeEach(fn () => Carbon::setTestNow('2026-11-03 03:00:00'));

    it('changes nothing until a second person approves, then creates the record with evidence kept', function () {
        $request = attCorrect($this->me['user'], [], 'same');

        expect($request->status())->toBe('in_review')->and(AttendanceRecord::count())->toBe(0)->and($request->evidence_sha256)->toHaveLength(64)
            ->and(attCorrect($this->me['user'], [], 'same'))->toBeNull()->and(fn () => attCorrect($this->me['user']))->toThrow(ValidationException::class);
        Storage::disk('attendance')->assertExists($request->evidence_path);

        attDecide();
        $row = AttendanceRecord::sole();
        expect($row->state)->toBe('validated')->and($row->source)->toBe('correction')->and($row->clock_in_at->toDateTimeString())->toBe('2026-11-02 01:00:00')
            ->and($row->clock_out_at->toDateTimeString())->toBe('2026-11-02 09:00:00')->and($row->needs_review)->toBeFalse()
            ->and(AttendanceEvent::where('source', 'correction')->count())->toBe(2)->and($request->fresh()->record_id)->toBe($row->id)->and($request->fresh()->status())->toBe('approved')
            ->and(AuditLog::where('action', 'attendance.correction.approved')->sole()->critical)->toBeTrue();
    });

    it('fills only what was asked and keeps the original evidence', function () {
        Carbon::setTestNow(F::NOW);
        $row = F::clock($this->me);
        Carbon::setTestNow('2026-11-03 03:00:00');
        attCorrect($this->me['user'], ['clock_in' => null, 'clock_out' => '16:10']);
        attDecide();

        expect($row->fresh()->clock_in_at->toDateTimeString())->toBe('2026-11-02 00:30:00')->and($row->fresh()->clock_out_at->toDateTimeString())->toBe('2026-11-02 09:10:00')
            ->and($row->events()->count())->toBe(2)->and($row->events()->first()->source)->toBe('self');
    });

    it('rolls a clock out past midnight over to the next day', function () {
        $worker = F::worker();
        S::published($worker['placement'], 0, S::night());
        Carbon::setTestNow('2026-11-04 03:00:00');
        attCorrect($worker['user'], ['work_date' => '2026-11-03', 'clock_in' => '22:05', 'clock_out' => '06:02']);
        attDecide();

        expect(AttendanceRecord::sole()->clock_out_at->toDateTimeString())->toBe('2026-11-03 23:02:00');
    });

    it('validates the request', function () {
        $bad = fn (array $data) => fn () => attCorrect($this->me['user'], $data);

        foreach ([['work_date' => 'kemarin'], ['work_date' => '2026-11-09'], ['clock_in' => '8 pagi'], ['clock_in' => null, 'clock_out' => null], ['reason' => ' '],
            ['evidence' => null], ['evidence' => UploadedFile::fake()->createWithContent('x.pdf', 'bukan pdf')], ['work_date' => '2026-11-03', 'clock_in' => '15:00']] as $data) {
            expect($bad($data))->toThrow(ValidationException::class);
        }

        F::parameter('att.correction_evidence_required', false);
        expect(attCorrect($this->me['user'], ['evidence' => null])->evidence_path)->toBeNull();
    });

    it('accepts a PDF as evidence', function () {
        $pdf = UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        expect(attCorrect($this->me['user'], ['evidence' => $pdf])->evidence_mime)->toBe('application/pdf');
    });

    it('waits for a published schedule before it can be approved', function () {
        $worker = F::worker();
        attCorrect($worker['user'], ['work_date' => '2026-11-03', 'clock_in' => '08:00', 'clock_out' => '09:00']);

        expect(fn () => attDecide())->toThrow(ValidationException::class)->and(AttendanceRecord::count())->toBe(0)->and(AttendanceCorrection::sole()->status())->toBe('in_review');
    });

    it('never lets the author approve, and drops or reopens on the other decisions', function () {
        $admin = OrgFixtures::user(['ATT.view', 'ATT.correct', 'ATT.review']);
        attCorrect($admin, ['employee_id' => $this->me['employee']->id]);

        expect(fn () => attDecide('approve', $admin))->toThrow(SelfApprovalException::class);
        attDecide('reject');
        expect(AttendanceCorrection::sole()->status())->toBe('rejected')->and(AttendanceRecord::count())->toBe(0);
        expect(attCorrect($admin, ['employee_id' => $this->me['employee']->id])->status())->toBe('in_review');
    });

    it('never lets people approve a correction of their own attendance', function () {
        $boss = F::reviewer();
        $this->me['employee']->update(['user_id' => $boss->id]);
        attCorrect(F::admin(), ['employee_id' => $this->me['employee']->id]);

        expect(fn () => attDecide('approve', $boss))->toThrow(ValidationException::class, __('att::att.errors.own_correction'))->and(AttendanceRecord::count())->toBe(0);
        attDecide();
        expect(AttendanceRecord::sole()->state)->toBe('validated');
    });

    it('lets staff request only for themselves, and administrators only within scope', function () {
        $someone = F::worker();
        $site = $this->me['placement']->site_id;
        $for = fn (User $actor) => fn () => attCorrect($actor, ['employee_id' => $this->me['employee']->id]);

        expect($for($someone['user']))->toThrow(AuthorizationException::class)->and($for(F::reviewer()))->toThrow(AuthorizationException::class)
            ->and($for(F::admin([['site', $site + 99]])))->toThrow(AuthorizationException::class)
            ->and(attCorrect(F::admin([['site', $site]]), ['employee_id' => $this->me['employee']->id])->site_id)->toBe($site);
    });
});
