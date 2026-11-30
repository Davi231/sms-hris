<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Shift\Actions\PublishShifts;
use App\Modules\Shift\Actions\SubmitShiftCorrection;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPublication;
use App\Modules\Shift\PublishPlanner;
use App\Modules\Shift\ShiftReader;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as F;

/*
| SHF-004 publikasi: Draft → Publish → Revised, versi lama disimpan; karyawan diberi tahu. EX-SHF: baris bermasalah diblokir, tanggal lewat butuh
| approval. UAT-SHF: override seorang tidak mengubah jadwal orang lain; transaksi lama tetap membaca versi lama.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

describe('publication', function () {
    it('publishes drafts once, atomically, with an audit trail', function () {
        $placement = F::placed();
        $row = F::draft($placement, 1);
        $actor = F::admin();
        $publish = fn () => app(PublishShifts::class)->handle($actor, ['from' => F::day(), 'to' => F::day(10)], 'same');

        expect(app(ShiftReader::class)->on($placement->employee_id, F::day(1)))->toBeNull();
        $publication = $publish();

        expect($publication->entry_count)->toBe(1)->and($row->fresh()->state)->toBe('published')->and($row->fresh()->publication_id)->toBe($publication->id)
            ->and(app(ShiftReader::class)->on($placement->employee_id, F::day(1))->id)->toBe($row->id)
            ->and(AuditLog::where('action', 'shift.published')->sole()->critical)->toBeTrue()
            ->and($publish())->toBeNull()->and(ShiftPublication::count())->toBe(1);
    });

    it('keeps the old version readable and unchangeable after a revision, and leaves colleagues alone', function () {
        $slot = AssignmentFixtures::slot();
        $andi = F::placed($slot);
        $budi = F::placed($slot);
        [$morning, $night] = [F::template(), F::night()];
        $old = F::published($andi, 1, $morning);
        $other = F::published($budi, 1, $morning);

        $new = F::draft($andi, 1, $night);
        expect($new->revision)->toBe(2)->and(app(ShiftReader::class)->on($andi->employee_id, F::day(1))->id)->toBe($old->id); // draf belum terlihat
        F::publish(1, 1);

        expect(app(ShiftReader::class)->on($andi->employee_id, F::day(1))->id)->toBe($new->id)->and($old->fresh()->state)->toBe('superseded')
            ->and($old->fresh()->starts_at->toDateTimeString())->toBe($old->starts_at->toDateTimeString())->and($old->fresh()->shift_code)->toBe($morning->code)
            ->and(app(ShiftReader::class)->find($old->id)->shift_code)->toBe($morning->code)
            ->and($other->fresh()->state)->toBe('published')->and($other->fresh()->updated_at->equalTo($other->updated_at))->toBeTrue()
            ->and(fn () => $old->fresh()->update(['note' => 'diubah']))->toThrow(RecordLockedException::class)
            ->and(fn () => $new->fresh()->update(['starts_at' => now()]))->toThrow(RecordLockedException::class)
            ->and(fn () => $new->fresh()->delete())->toThrow(RecordLockedException::class);
    });

    it('withdraws a published day through a new version', function () {
        $placement = F::placed();
        $old = F::published($placement, 1);
        F::draft($placement, 1, null, ['kind' => 'none', 'note' => 'Ditarik']);
        F::publish(1, 1);

        expect(app(ShiftReader::class)->on($placement->employee_id, F::day(1)))->toBeNull()->and($old->fresh()->state)->toBe('superseded')->and(ShiftEntry::count())->toBe(2);
    });

    it('blocks only the broken rows and says why', function () {
        $slot = AssignmentFixtures::slot();
        $good = F::placed($slot);
        $bad = F::placed($slot);
        $okRow = F::draft($good, 1);
        $badRow = F::draft($bad, 5);
        $bad->update(['end_date' => F::day(3)]); // penempatan berubah setelah draf dibuat

        $preview = app(PublishPlanner::class)->preview(F::admin(), ['from' => F::day(), 'to' => F::day(10)]);
        expect($preview['ready']->pluck('id')->all())->toBe([$okRow->id])->and($preview['blocked'])->toHaveCount(1)->and($preview['blocked'][0]['errors'])->not->toBeEmpty();

        $publication = F::publish(0, 10);
        expect($publication->entry_count)->toBe(1)->and($publication->getAttribute('blocked_count'))->toBe(1)->and($badRow->fresh()->state)->toBe('draft');
        expect(fn () => F::publish(0, 10))->toThrow(ValidationException::class);
    });

    it('refuses to publish when the drafts changed since the preview', function () {
        $placement = F::placed();
        F::draft($placement, 1);
        $actor = F::admin();
        $filter = ['from' => F::day(), 'to' => F::day(10)];
        $seen = app(PublishPlanner::class)->preview($actor, $filter)['version'];
        F::draft($placement, 2);

        expect(fn () => app(PublishShifts::class)->handle($actor, $filter, 'p1', $seen))->toThrow(ValidationException::class)->and(ShiftEntry::where('state', 'published')->count())->toBe(0);
    });

    it('needs SHF.publish, and publishes only what lies in that scope', function () {
        [$mine, $theirs] = [AssignmentFixtures::slot(), AssignmentFixtures::slot()];
        $a = F::draft(F::placed($mine), 1);
        $b = F::draft(F::placed($theirs), 1);

        expect(fn () => F::publish(0, 5, F::manager()))->toThrow(AuthorizationException::class);
        F::publish(0, 5, F::admin([['site', $mine['site']->id]]));
        expect($a->fresh()->state)->toBe('published')->and($b->fresh()->state)->toBe('draft');
    });

    it('notifies each affected employee account once, without schedule details', function () {
        $user = User::factory()->create();
        $employee = AssignmentFixtures::employee();
        $employee->update(['user_id' => $user->id]);
        $placement = F::placed(null, $employee);
        F::draft($placement, 1);
        F::draft($placement, 2);
        F::draft(F::placed(), 1); // tanpa akun
        F::publish(0, 10);

        $message = InboxMessage::where('event_key', 'shf.schedule.published')->sole();
        expect($message->recipient_id)->toBe($user->id)->and($message->params)->toBe(['count' => '2'])->and($message->link_route)->toBe('shf.mine');
    });
});

describe('past dates (EX-SHF)', function () {
    beforeEach(function () {
        $this->placement = F::placed(null, null, ['start_date' => F::day()]);
        $this->old = F::published($this->placement, 1);
        $this->night = F::night();
        Carbon::setTestNow('2026-11-05 03:00:00'); // hari ke-1 sudah lewat
        $this->fix = F::draft($this->placement, -2, $this->night);
        $this->filter = ['from' => F::day(-10), 'to' => F::day(10)];
    });

    it('does not publish them directly but sends them for approval', function () {
        expect(fn () => F::publish(-10, 10))->toThrow(ValidationException::class)->and($this->fix->fresh()->state)->toBe('draft');

        $author = F::admin();
        expect(fn () => app(SubmitShiftCorrection::class)->handle($author, $this->filter, ' ', 'c0'))->toThrow(ValidationException::class);
        $correction = app(SubmitShiftCorrection::class)->handle($author, $this->filter, 'Salah input jam', 'c1');

        expect($correction->status())->toBe('in_review')->and($this->fix->fresh()->state)->toBe('in_review')->and($this->fix->fresh()->correction_id)->toBe($correction->id)
            ->and($this->old->fresh()->state)->toBe('published')->and(app(SubmitShiftCorrection::class)->handle($author, $this->filter, 'ulang', 'c1'))->toBeNull()
            ->and(fn () => F::draft($this->placement, -2))->toThrow(ValidationException::class);
    });

    it('publishes after a second person approves, never the author', function () {
        $author = O::user(['SHF.view', 'SHF.correct', 'SHF.review']);
        app(SubmitShiftCorrection::class)->handle($author, $this->filter, 'Salah input jam', 'c1');
        $request = ApprovalRequest::where('transaction_type', 'shf.correction')->sole();
        $decide = fn (User $who) => app(ApprovalEngine::class)->decide($request->fresh(), $who, 'approve', null, 'a-'.uniqid());

        expect(fn () => $decide($author))->toThrow(SelfApprovalException::class);
        $reviewer = F::reviewer();
        $decide($reviewer);

        expect($this->fix->fresh()->state)->toBe('published')->and($this->old->fresh()->state)->toBe('superseded')
            ->and(ShiftCorrection::sole()->approved_by)->toBe($reviewer->id)->and(AuditLog::where('action', 'shift.correction.approved')->sole()->critical)->toBeTrue();
    });

    it('drops rejected changes and reopens returned ones', function (string $decision, string $state) {
        app(SubmitShiftCorrection::class)->handle(F::admin(), $this->filter, 'Koreksi', 'c1');
        app(ApprovalEngine::class)->decide(ApprovalRequest::where('transaction_type', 'shf.correction')->sole(), F::reviewer(), $decision, 'Catatan', 'a1');

        expect($this->fix->fresh()->state)->toBe($state)->and($this->old->fresh()->state)->toBe('published');
    })->with([['reject', 'discarded'], ['return', 'draft']]);

    it('cancels the approval when the change is no longer valid', function () {
        app(SubmitShiftCorrection::class)->handle(F::admin(), $this->filter, 'Koreksi', 'c1');
        $this->placement->site->update(['status' => 'inactive']);

        expect(fn () => app(ApprovalEngine::class)->decide(ApprovalRequest::where('transaction_type', 'shf.correction')->sole(), F::reviewer(), 'approve', null, 'a1'))->toThrow(ValidationException::class)
            ->and($this->fix->fresh()->state)->toBe('in_review');
    });
});

describe('placement changes (ASN-003)', function () {
    beforeEach(function () {
        $this->slot = AssignmentFixtures::slot();
        $this->placement = F::placed($this->slot);
        F::published($this->placement, 20);
        $this->asn = AssignmentFixtures::manager();
    });

    it('are refused while published shifts fall outside the new period', function () {
        $end = fn () => app(ChangeAssignmentEnd::class)->handle($this->asn, $this->placement->fresh(), F::day(10), 'Selesai', 'e-'.uniqid());
        $target = AssignmentFixtures::slot();
        $mutate = fn () => app(MutateAssignment::class)->handle($this->asn, $this->placement->fresh(), AssignmentFixtures::data($target, null, ['start_date' => F::day(15), 'end_date' => F::day(60), 'reason' => 'Pindah']), 'm-'.uniqid());

        expect($end)->toThrow(ValidationException::class)->and($mutate)->toThrow(ValidationException::class)->and($this->placement->fresh()->end_date->toDateString())->toBe(F::day(90))
            ->and(app(ChangeAssignmentEnd::class)->handle($this->asn, $this->placement->fresh(), F::day(20), 'Sampai hari shift', 'ok')->end_date->toDateString())->toBe(F::day(20));
    });

    it('go through once the shifts are withdrawn and published', function () {
        F::draft($this->placement, 20, null, ['kind' => 'none']);
        $end = fn () => app(ChangeAssignmentEnd::class)->handle($this->asn, $this->placement->fresh(), F::day(10), 'Selesai', 'e-'.uniqid());
        expect($end)->toThrow(ValidationException::class); // penarikan belum terbit
        F::publish(20, 20);

        expect($end()->end_date->toDateString())->toBe(F::day(10));
    });

    it('refuses cancelling a scheduled placement that has published shifts', function () {
        $planned = F::placed(null, null, ['start_date' => F::day(5)]);
        F::published($planned, 6);

        expect(fn () => app(CancelAssignment::class)->handle($this->asn, $planned->fresh(), 'Batal', 'c1'))->toThrow(ValidationException::class)->and($planned->fresh()->cancelled_at)->toBeNull();
    });
});
