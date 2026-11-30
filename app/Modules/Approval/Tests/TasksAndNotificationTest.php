<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\PendingApprovalReminders;
use App\Modules\Approval\TaskInbox;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\ReminderRule;
use App\Modules\Notification\ReminderRunner;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;
use Tests\Support\ApprovalFixtures as F;

/*
| APR-002 inbox tugas (hanya tugas aktif dalam scope) dan integrasi NTF: tugas baru, keputusan,
| pengingat; isi tanpa nominal; kegagalan notifikasi tidak membatalkan keputusan.
*/

beforeEach(fn () => F::boot());

function open(?User $creator = null, array $attributes = [])
{
    $creator ??= F::user();

    return app(ApprovalEngine::class)->submit(F::subject($creator, $attributes), F::TYPE, $creator, 'Pengajuan uji', 'sub-'.uniqid());
}

describe('task inbox', function () {
    it('lists only active tasks the user may act on, at the current position', function () {
        F::workflow([[1, 'Reviu', 'TST.review'], [2, 'Persetujuan', 'TST.approve']]);
        $reviewer = F::user(['TST.review']);
        $approver = F::user(['TST.approve']);
        $request = open();

        expect(app(TaskInbox::class)->tasksFor($reviewer))->toHaveCount(1)->and(app(TaskInbox::class)->tasksFor($approver))->toHaveCount(0)
            ->and(app(TaskInbox::class)->tasksFor(F::user()))->toHaveCount(0);

        app(ApprovalEngine::class)->decide($request, $reviewer, 'approve', null, 'k1');

        expect(app(TaskInbox::class)->tasksFor($reviewer))->toHaveCount(0)->and(app(TaskInbox::class)->tasksFor($approver))->toHaveCount(1);
    });

    it('respects scope, hides the requester\'s own request, and ignores finished ones', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $siteNine = F::user(['TST.approve'], [['site', 9]]);
        $siteFour = F::user(['TST.approve'], [['site', 4]]);
        $request = open(attributes: ['site_id' => 9]);
        $mine = F::user(['TST.approve']);
        open($mine, ['site_id' => 9]);

        expect(app(TaskInbox::class)->tasksFor($siteNine)->pluck('request.id')->all())->toContain($request->id)
            ->and(app(TaskInbox::class)->tasksFor($siteFour))->toHaveCount(0)
            ->and(app(TaskInbox::class)->tasksFor($mine)->pluck('request.requester_id')->all())->not->toContain($mine->id);

        app(ApprovalEngine::class)->decide($request, $siteNine, 'reject', 'tidak sesuai', 'k1');
        expect(app(TaskInbox::class)->tasksFor($siteNine)->pluck('request.id')->all())->not->toContain($request->id);
    });

    it('shows delegated tasks and fallback tasks, labelled by how the user got them', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $fallback = F::user(['APR.fallback']);
        $request = open();
        expect(app(TaskInbox::class)->tasksFor($fallback)->first()['via'])->toBe('fallback');

        $delegator = F::user(['TST.approve']);
        $delegate = F::user();
        ApprovalDelegation::create(['delegator_id' => $delegator->id, 'delegate_id' => $delegate->id, 'transaction_types' => [F::TYPE],
            'effective_from' => BusinessDate::now()->subDay()->toDateString(), 'effective_to' => BusinessDate::now()->addWeek()->toDateString(), 'status' => 'active']);

        expect(app(TaskInbox::class)->tasksFor($delegate)->first()['via'])->toBe('delegated')
            ->and(app(TaskInbox::class)->tasksFor($fallback))->toHaveCount(0); // ada approver aktif: fallback tidak berlaku
        expect($request->fresh()->status)->toBe('in_review');
    });
});

describe('notifications', function () {
    it('notifies the eligible approvers of the first step, once per position, without amounts', function () {
        F::workflow([[1, 'Reviu', 'TST.review'], [2, 'Persetujuan', 'TST.approve']]);
        $reviewer = F::user(['TST.review']);
        $approver = F::user(['TST.approve']);
        $outsider = F::user();
        $creator = F::user(attributes: ['name' => 'Siti Aminah']);

        $request = open($creator);

        $message = InboxMessage::where('recipient_id', $reviewer->id)->sole();
        expect($message->event_key)->toBe('approval.task.assigned')->and($message->link_route)->toBe('approvals.show')->and($message->link_params)->toBe([$request->public_id])
            ->and($message->params)->toMatchArray(['type' => F::TYPE, 'requester' => 'Siti Aminah', 'request' => $request->public_id]);
        expect(InboxMessage::where('recipient_id', $approver->id)->count())->toBe(0)->and(InboxMessage::where('recipient_id', $outsider->id)->count())->toBe(0)
            ->and(InboxMessage::where('recipient_id', $creator->id)->count())->toBe(0);

        app(ApprovalEngine::class)->decide($request, $reviewer, 'approve', null, 'k1');
        expect(InboxMessage::where('recipient_id', $approver->id)->where('event_key', 'approval.task.assigned')->count())->toBe(1);
    });

    it('tells the requester about the final decision, and never includes the reason text', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        $creator = F::user();
        $request = open($creator);

        app(ApprovalEngine::class)->decide($request, $approver, 'reject', 'Nominal Rp 5.000.000 tidak wajar', 'k1');

        $message = InboxMessage::where('recipient_id', $creator->id)->where('event_key', 'approval.request.rejected')->sole();
        expect(json_encode($message->params))->not->toContain('5.000.000')->and(json_encode($message->render()))->not->toContain('5.000.000');
    });

    it('notifies delegates and the fallback holders when no approver is eligible', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $fallback = F::user(['APR.fallback']);

        open();

        expect(InboxMessage::where('recipient_id', $fallback->id)->where('event_key', 'approval.task.assigned')->count())->toBe(1);
    });

    it('does not undo the decision when the notification write fails (BR-09)', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        $request = open();
        InboxMessage::creating(fn () => throw new RuntimeException('inbox down'));

        $final = app(ApprovalEngine::class)->decide($request, $approver, 'approve', null, 'k1');

        expect($final->status)->toBe('approved');
        InboxMessage::flushEventListeners();
    });
});

describe('reminders', function () {
    it('reminds the eligible approvers of a request that has waited too long, per position and rule', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        ReminderRule::create(['event_key' => 'approval.task.reminder', 'source' => 'approval.pending', 'after_minutes' => 60, 'repeat_minutes' => null, 'max_repeats' => 0, 'enabled' => true]);
        open();
        InboxMessage::query()->delete();

        app(ReminderRunner::class)->run([app(PendingApprovalReminders::class)]);
        expect(InboxMessage::where('recipient_id', $approver->id)->count())->toBe(0); // belum cukup lama

        $this->travel(2)->hours();
        app(ReminderRunner::class)->run([app(PendingApprovalReminders::class)]);
        app(ReminderRunner::class)->run([app(PendingApprovalReminders::class)]);

        expect(InboxMessage::where('recipient_id', $approver->id)->where('event_key', 'approval.task.reminder')->count())->toBe(1);
    });
});
