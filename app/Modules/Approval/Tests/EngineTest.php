<?php

use App\Models\User;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditImmutableException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApprovalFixtures as F;

/*
| APR-001/003 engine: workflow berurutan dan paralel, snapshot, tidak ada self-approval, row lock
| (satu keputusan final), alasan wajib, fallback resmi, dan delegasi terbatas.
*/

beforeEach(fn () => F::boot());

function engine(): ApprovalEngine
{
    return app(ApprovalEngine::class);
}

function submit(?User $creator = null, array $attributes = [], ?string $key = null): ApprovalRequest
{
    $creator ??= F::user();
    $subject = F::subject($creator, $attributes);

    return engine()->submit($subject, F::TYPE, $creator, 'Pengajuan uji', $key ?? 'sub-'.uniqid());
}

function decide(ApprovalRequest $request, User $actor, string $decision = 'approve', ?string $reason = null, ?string $key = null, ?int $version = null): ?ApprovalRequest
{
    return engine()->decide($request->fresh(), $actor, $decision, $reason, $key ?? 'dec-'.uniqid(), $version);
}

describe('submit and workflow resolution', function () {
    it('submits a draft: resolves the workflow, stores the snapshot, starts at the first step', function () {
        Event::fake([ApprovalSubmitted::class]);
        $wf = F::workflow([[1, 'Reviu', 'TST.review'], [2, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();

        $request = submit($creator);

        expect($request->status)->toBe('in_review')->and($request->current_position)->toBe(1)->and($request->requester_id)->toBe($creator->id)
            ->and($request->workflow_id)->toBe($wf->id)->and($request->public_id)->toHaveLength(26)->and($request->transaction_type)->toBe(F::TYPE)
            ->and($request->workflow_snapshot['workflow']['version'])->toBe(1)->and($request->workflow_snapshot['steps'])->toHaveCount(2)
            ->and($request->workflow_snapshot['steps'][0])->toMatchArray(['position' => 1, 'name' => 'Reviu', 'permission' => 'TST.review']);
        Event::assertDispatched(ApprovalSubmitted::class);
        $log = AuditLog::where('action', 'approval.submitted')->sole();
        expect($log->critical)->toBeTrue()->and($log->actor_id)->toBe($creator->id);
    });

    it('refuses to submit without a workflow for the type and scope (no implicit approval)', function () {
        expect(fn () => submit())->toThrow(ValidationException::class);
        expect(ApprovalRequest::count())->toBe(0);
    });

    it('prefers the most specific effective active workflow', function () {
        F::workflow([[1, 'Umum', 'TST.approve']]);
        $site = F::workflow([[1, 'Site 9', 'TST.approve']], scope: ['site', 9], version: 1);
        F::workflow([[1, 'Draf', 'TST.approve']], scope: ['site', 9], status: 'draft', version: 2);
        F::workflow([[1, 'Nanti', 'TST.approve']], scope: ['site', 9], version: 3, from: BusinessDate::now()->addMonth()->toDateString());
        $creator = F::user();

        expect(submit($creator, ['site_id' => 9])->workflow_id)->toBe($site->id);
        expect(submit($creator, ['site_id' => 4])->workflow_snapshot['steps'][0]['name'])->toBe('Umum');
    });

    it('keeps the snapshot when the workflow changes afterwards', function () {
        $wf = F::workflow([[1, 'Reviu', 'TST.approve']]);
        $request = submit();

        $wf->steps()->update(['name' => 'Diubah', 'permission' => 'TST.other']);
        $wf->update(['status' => 'retired', 'effective_to' => BusinessDate::today()]);

        expect($request->fresh()->workflow_snapshot['steps'][0])->toMatchArray(['name' => 'Reviu', 'permission' => 'TST.approve']);
        $approver = F::user(['TST.approve']);
        expect(decide($request, $approver)->status)->toBe('approved'); // memakai snapshot, bukan definisi terbaru
    });

    it('only lets the creator submit, only drafts or returned items, and one open request per subject', function () {
        F::workflow([[1, 'Reviu', 'TST.approve']]);
        $creator = F::user();
        $subject = F::subject($creator);

        expect(fn () => engine()->submit($subject, F::TYPE, F::user(), 'x', 'k1'))->toThrow(AuthorizationException::class);

        engine()->submit($subject, F::TYPE, $creator, 'x', 'k2');
        expect(fn () => engine()->submit($subject->fresh(), F::TYPE, $creator, 'x', 'k3'))->toThrow(ValidationException::class);
    });

    it('submits once per idempotency key', function () {
        F::workflow([[1, 'Reviu', 'TST.approve']]);
        $creator = F::user();
        $subject = F::subject($creator);

        $first = engine()->submit($subject, F::TYPE, $creator, 'x', 'sama');
        $second = engine()->submit($subject->fresh(), F::TYPE, $creator, 'x', 'sama');

        expect($first)->not->toBeNull()->and($second)->toBeNull()->and(ApprovalRequest::count())->toBe(1);
    });
});

describe('sequential decisions', function () {
    it('moves step by step and finalises on the last approval', function () {
        F::workflow([[1, 'Reviu', 'TST.review'], [2, 'Persetujuan', 'TST.approve']]);
        $reviewer = F::user(['TST.review']);
        $approver = F::user(['TST.approve']);
        Event::fake([ApprovalFinalized::class]);
        $request = submit();

        $afterFirst = decide($request, $reviewer);
        expect($afterFirst->status)->toBe('in_review')->and($afterFirst->current_position)->toBe(2);
        Event::assertNotDispatched(ApprovalFinalized::class);

        $final = decide($afterFirst, $approver);
        expect($final->status)->toBe('approved')->and($final->decided_at)->not->toBeNull()->and($final->finalized_by)->toBe($approver->id);
        Event::assertDispatchedTimes(ApprovalFinalized::class, 1);
        expect(ApprovalDecision::where('request_id', $request->id)->pluck('decision', 'position')->all())->toBe([1 => 'approve', 2 => 'approve']);
        expect(AuditLog::where('action', 'approval.approved')->sole()->critical)->toBeTrue()
            ->and(AuditLog::where('action', 'approval.step.decided')->count())->toBe(2);
    });

    it('does not let a step-2 approver decide at step 1, nor a step-1 approver at step 2', function () {
        F::workflow([[1, 'Reviu', 'TST.review'], [2, 'Persetujuan', 'TST.approve']]);
        $reviewer = F::user(['TST.review']);
        $approver = F::user(['TST.approve']);
        $request = submit();

        expect(fn () => decide($request, $approver))->toThrow(AuthorizationException::class);
        $next = decide($request, $reviewer);
        expect(fn () => decide($next, $reviewer))->toThrow(AuthorizationException::class);
        expect($next->fresh()->current_position)->toBe(2);
    });

    it('updates the subject status through the domain listener inside the same transaction', function () {
        F::workflow([[1, 'Reviu', 'TST.approve']]);
        $creator = F::user();
        $subject = F::subject($creator);
        $request = engine()->submit($subject, F::TYPE, $creator, 'x', 'k1');

        expect($subject->fresh()->approval_status)->toBe('in_review');
        decide($request, F::user(['TST.approve']));
        expect($subject->fresh()->approval_status)->toBe('approved');
    });
});

describe('parallel steps', function () {
    it('needs every slot of the position and finalises exactly once', function () {
        F::workflow([[1, 'Hukum', 'TST.legal', 'APR.fallback', 1], [1, 'Keuangan', 'TST.finance', 'APR.fallback', 2]]);
        $legal = F::user(['TST.legal']);
        $finance = F::user(['TST.finance']);
        Event::fake([ApprovalFinalized::class]);
        $request = submit();

        $one = decide($request, $finance);
        expect($one->status)->toBe('in_review')->and($one->current_position)->toBe(1);
        $two = decide($one, $legal);

        expect($two->status)->toBe('approved');
        Event::assertDispatchedTimes(ApprovalFinalized::class, 1);
        expect(AuditLog::where('action', 'approval.approved')->count())->toBe(1);
    });

    it('does not let one person fill two slots of the same position', function () {
        F::workflow([[1, 'A', 'TST.approve', 'APR.fallback', 1], [1, 'B', 'TST.approve', 'APR.fallback', 2]]);
        $both = F::user(['TST.approve']);
        $other = F::user(['TST.approve']);
        $request = submit();

        $after = decide($request, $both);
        expect(fn () => decide($after, $both))->toThrow(ValidationException::class);
        expect(decide($after, $other)->status)->toBe('approved');
    });
});

describe('one final decision (UAT-APR)', function () {
    it('gives the second concurrent approver a conflict, never a second decision', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $first = F::user(['TST.approve']);
        $second = F::user(['TST.approve']);
        $request = submit();

        // Keduanya membuka halaman yang sama (versi sama); yang kedua memutuskan setelah yang pertama.
        $version = $request->lock_version;
        decide($request, $first, version: $version);

        expect(fn () => decide($request, $second, version: $version))->toThrow(ValidationException::class);
        expect(fn () => decide($request, $second, 'reject', 'terlambat'))->toThrow(ValidationException::class);
        expect(ApprovalDecision::where('request_id', $request->id)->count())->toBe(1)->and($request->fresh()->status)->toBe('approved');
    });

    it('rejects a stale lock version even while the request is still open', function () {
        F::workflow([[1, 'A', 'TST.approve', 'APR.fallback', 1], [1, 'B', 'TST.approve', 'APR.fallback', 2]]);
        $request = submit();
        $stale = $request->lock_version;
        decide($request, F::user(['TST.approve']));

        expect(fn () => decide($request, F::user(['TST.approve']), version: $stale))->toThrow(ValidationException::class);
    });

    it('decides once per idempotency key', function () {
        F::workflow([[1, 'A', 'TST.approve', 'APR.fallback', 1], [1, 'B', 'TST.approve', 'APR.fallback', 2]]);
        $approver = F::user(['TST.approve']);
        $request = submit();

        $first = decide($request, $approver, key: 'sama');
        $second = decide($request, $approver, key: 'sama');

        expect($first)->not->toBeNull()->and($second)->toBeNull()->and(ApprovalDecision::where('request_id', $request->id)->count())->toBe(1);
    });

    it('keeps decisions immutable', function () {
        F::workflow([[1, 'A', 'TST.approve']]);
        $request = submit();
        decide($request, F::user(['TST.approve']));
        $decision = ApprovalDecision::sole();

        expect(fn () => $decision->update(['decision' => 'reject']))->toThrow(AuditImmutableException::class);
        expect(fn () => $decision->delete())->toThrow(AuditImmutableException::class);
    });
});

describe('separation of duties', function () {
    it('never lets the requester approve their own transaction when separation is required', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user(['TST.approve']);
        $request = submit($creator);

        expect(fn () => decide($request, $creator))->toThrow(SelfApprovalException::class);
        expect($request->fresh()->status)->toBe('in_review')->and(ApprovalDecision::count())->toBe(0);
    });

    it('also blocks self-approval for non-"approve" permissions when separation is required', function () {
        F::workflow([[1, 'Reviu', 'TST.review']]);
        $creator = F::user(['TST.review']);
        $request = submit($creator);

        expect(fn () => decide($request, $creator))->toThrow(SelfApprovalException::class);
    });

    it('lets the requester decide a non-critical step when the workflow waives separation', function () {
        F::workflow([[1, 'Reviu', 'TST.review']], separation: false);
        $creator = F::user(['TST.review']);
        $request = submit($creator);

        expect(decide($request, $creator)->status)->toBe('approved');
    });
});

describe('who may decide', function () {
    it('refuses people without the permission, out of scope, or inactive', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $request = submit(attributes: ['site_id' => 9]);

        expect(fn () => decide($request, F::user()))->toThrow(AuthorizationException::class);
        expect(fn () => decide($request, F::user(['TST.approve'], [['site', 4]])))->toThrow(AuthorizationException::class);
        expect(fn () => decide($request, F::user(['TST.approve'], attributes: ['status' => 'inactive'])))->toThrow(AuthorizationException::class);
        expect(decide($request, F::user(['TST.approve'], [['site', 9]]))->status)->toBe('approved');
    });

    it('records a denial in the security log', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $request = submit();
        $outsider = F::user();

        try {
            decide($request, $outsider);
        } catch (AuthorizationException) {
        }

        expect(AuditLog::where('action', 'access.denied')->where('actor_id', $outsider->id)->exists())->toBeTrue();
    });
});

describe('reject, return and resubmit', function () {
    it('requires a reason to reject or return, and finalises', function (string $decision, string $status) {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        $request = submit();

        expect(fn () => decide($request, $approver, $decision))->toThrow(ValidationException::class);
        expect(fn () => decide($request, $approver, $decision, '   '))->toThrow(ValidationException::class);

        $final = decide($request, $approver, $decision, 'data belum lengkap');
        expect($final->status)->toBe($status);
        expect(ApprovalDecision::sole()->reason)->toBe('data belum lengkap');
        expect(AuditLog::where('action', "approval.{$status}")->sole()->critical)->toBeTrue();
    })->with([['reject', 'rejected'], ['return', 'returned']]);

    it('lets a returned subject be revised and resubmitted as a new request with a fresh snapshot', function () {
        $wf = F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $subject = F::subject($creator);
        $first = engine()->submit($subject, F::TYPE, $creator, 'x', 'k1');
        decide($first, F::user(['TST.approve']), 'return', 'revisi');
        expect($subject->fresh()->approval_status)->toBe('returned');

        $wf->steps()->update(['name' => 'Persetujuan v2']);
        $second = engine()->submit($subject->fresh(), F::TYPE, $creator, 'x', 'k2');

        expect($second->id)->not->toBe($first->id)->and($second->previous_request_id)->toBe($first->id)
            ->and($second->workflow_snapshot['steps'][0]['name'])->toBe('Persetujuan v2')->and($first->fresh()->workflow_snapshot['steps'][0]['name'])->toBe('Persetujuan');
    });

    it('does not allow a decision on a finalised request', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $request = submit();
        decide($request, F::user(['TST.approve']), 'reject', 'tidak sesuai');

        expect(fn () => decide($request, F::user(['TST.approve'])))->toThrow(ValidationException::class);
    });
});

describe('cancel', function () {
    it('lets the requester or an APR.cancel holder cancel before the final point, with a reason', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $subject = F::subject($creator);
        $request = engine()->submit($subject, F::TYPE, $creator, 'x', 'k1');

        expect(fn () => engine()->cancel($request, F::user(), 'iseng', 'c1'))->toThrow(AuthorizationException::class);
        expect(fn () => engine()->cancel($request, $creator, ' ', 'c2'))->toThrow(ValidationException::class);

        $done = engine()->cancel($request, $creator, 'salah ajukan', 'c3');
        expect($done->status)->toBe('cancelled')->and($subject->fresh()->approval_status)->toBe('cancelled');
        expect(fn () => engine()->cancel($done, $creator, 'lagi', 'c4'))->toThrow(ValidationException::class);

        $other = submit(F::user());
        expect(engine()->cancel($other, F::user(['APR.cancel']), 'dibatalkan admin', 'c5')->status)->toBe('cancelled');
        expect(AuditLog::where('action', 'approval.cancelled')->count())->toBe(2);
    });

    it('cannot cancel an approved request (correct it with a new transaction or reversal)', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $request = submit();
        $approved = decide($request, F::user(['TST.approve']));

        expect(fn () => engine()->cancel($approved, $request->requester, 'x', 'c1'))->toThrow(ValidationException::class);
    });
});

describe('fallback (EX-APR)', function () {
    it('routes to the official fallback only when no active approver exists, never auto-approving', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $fallback = F::user(['APR.fallback']);
        $request = submit();

        // Tidak ada pemegang TST.approve sama sekali -> fallback boleh memutuskan; status tidak berubah sendiri.
        expect($request->fresh()->status)->toBe('in_review');
        $final = decide($request, $fallback);

        expect($final->status)->toBe('approved')->and(ApprovalDecision::sole()->via_fallback)->toBeTrue();
        expect(AuditLog::where('action', 'approval.fallback.used')->sole()->critical)->toBeTrue();
    });

    it('treats an inactive approver as absent, and does not let the fallback decide while an active one exists', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $inactive = F::user(['TST.approve'], attributes: ['status' => 'inactive']);
        $fallback = F::user(['APR.fallback']);
        $request = submit();

        expect(decide($request, $fallback)->status)->toBe('approved');

        $second = submit();
        F::user(['TST.approve']); // sekarang ada approver aktif
        expect(fn () => decide($second, $fallback))->toThrow(AuthorizationException::class);
        expect($inactive->fresh()->status->value)->toBe('inactive');
    });
});

describe('delegation (APR-004)', function () {
    function delegation(User $delegator, User $delegate, array $overrides = []): ApprovalDelegation
    {
        return ApprovalDelegation::create($overrides + [
            'delegator_id' => $delegator->id, 'delegate_id' => $delegate->id, 'transaction_types' => [F::TYPE],
            'effective_from' => BusinessDate::now()->subDay()->toDateString(), 'effective_to' => BusinessDate::now()->addWeek()->toDateString(), 'status' => 'active',
        ]);
    }

    it('lets a delegate decide on behalf of an eligible delegator within the window and type', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $delegator = F::user(['TST.approve']);
        $delegate = F::user();
        delegation($delegator, $delegate);
        $request = submit();

        $final = decide($request, $delegate);

        $decision = ApprovalDecision::sole();
        expect($final->status)->toBe('approved')->and($decision->actor_id)->toBe($delegate->id)->and($decision->on_behalf_of)->toBe($delegator->id);
    });

    it('refuses an expired, revoked, other-type, or ineligible-delegator delegation', function (array $override) {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $delegator = F::user(['TST.approve']);
        $delegate = F::user();
        delegation($delegator, $delegate, $override);
        $request = submit();

        expect(fn () => decide($request, $delegate))->toThrow(AuthorizationException::class);
    })->with([
        'expired' => [['effective_from' => '2020-01-01', 'effective_to' => '2020-02-01']],
        'not started' => [['effective_from' => '2999-01-01', 'effective_to' => '2999-02-01']],
        'revoked' => [['status' => 'revoked']],
        'other type' => [['transaction_types' => ['lain.jenis']]],
    ]);

    it('does not let the delegator\'s own authority exceed their scope, and never lets the requester act through a delegate', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $delegatorOutOfScope = F::user(['TST.approve'], [['site', 4]]);
        $delegate = F::user();
        delegation($delegatorOutOfScope, $delegate);
        $request = submit(attributes: ['site_id' => 9]);

        expect(fn () => decide($request, $delegate))->toThrow(AuthorizationException::class);

        $creator = F::user();
        $approver = F::user(['TST.approve']);
        delegation($approver, $creator);
        expect(fn () => decide(submit($creator), $creator))->toThrow(SelfApprovalException::class);
    });
});
