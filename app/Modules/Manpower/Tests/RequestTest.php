<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Manpower\Actions\CancelManpowerRequest;
use App\Modules\Manpower\Actions\CloseManpowerRequest;
use App\Modules\Manpower\Actions\SaveManpowerRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Manpower\ManpowerGate;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\SiteFixtures;

/*
| MAN-001 permintaan tenaga dan MAN-002 approval. WF-MAN: Draft → Submitted → Approved → (Partially) Filled → Closed.
| Permintaan tidak boleh melebihi kekurangan pada tanggal target, kecuali pemegang MAN.review dengan alasan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

function manErrors(Closure $attempt): array
{
    try {
        $attempt();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function manDecide(ApprovalRequest $request, string $decision = 'approve', ?string $reason = null, $actor = null)
{
    return app(ApprovalEngine::class)->decide($request, $actor ?? F::reviewer(), $decision, $reason, 'de-'.uniqid());
}

describe('request', function () {
    it('saves position, quantity, site, target date, and reason as a draft, once per key', function () {
        $slot = F::slot(10);
        $actor = F::submitter();
        $save = fn () => app(SaveManpowerRequest::class)->handle($actor, null, F::data($slot, ['quantity' => 3]), 'same');

        $request = $save();

        expect($save())->toBeNull()->and(ManpowerRequest::count())->toBe(1)->and($request->status)->toBe('draft')->and($request->type)->toBe('new')->and($request->quantity)->toBe(3)
            ->and($request->site_id)->toBe($slot['site']->id)->and($request->number())->toBe('MPR-'.str_pad((string) $request->id, 5, '0', STR_PAD_LEFT))
            ->and(ManpowerChange::where('request_id', $request->id)->count())->toBe(1)->and(AuditLog::where('action', 'manpower.saved')->count())->toBe(1);
    });

    it('edits a draft and raises its version', function () {
        $slot = F::slot(10);
        $actor = F::manager();
        $request = F::draft($slot, [], $actor);

        $edited = app(SaveManpowerRequest::class)->handle($actor, $request, F::data($slot, ['quantity' => 4]), 'e1');

        expect($edited->quantity)->toBe(4)->and($edited->version)->toBe(2)->and(ManpowerRequest::count())->toBe(1);
    });

    it('refuses invalid requests', function (Closure $override, string $field) {
        $slot = F::slot(10);

        expect(manErrors(fn () => F::draft($slot, $override($slot))))->toContain($field)->and(ManpowerRequest::count())->toBe(0);
    })->with([
        'zero quantity' => [fn () => ['quantity' => 0], 'quantity'],
        'huge quantity' => [fn () => ['quantity' => 100001], 'quantity'],
        'no reason' => [fn () => ['reason' => '  '], 'reason'],
        'past target' => [fn () => ['target_date' => '2026-11-01'], 'target_date'],
        'target after project' => [fn () => ['target_date' => '2029-01-01'], 'target_date'],
        'nonsense date' => [fn () => ['target_date' => 'besok'], 'target_date'],
        'unknown position' => [fn () => ['position_id' => 999999], 'position_id'],
        'unlinked site' => [fn () => ['site_id' => SiteFixtures::active()->id], 'site_id'],
        'site quota without a site' => [fn () => ['site_id' => null], 'site_id'],
        'project not active' => [function ($slot) {
            $slot['project']->update(['status' => 'closing']);

            return [];
        }, 'project_id'],
    ]);

    it('allows a request without a site when the quota is project-wide', function () {
        $slot = F::slot(10, perSite: false);

        expect(F::draft($slot, ['site_id' => null])->site_id)->toBeNull()->and(F::draft($slot)->site_id)->toBe($slot['site']->id);
    });
});

describe('capacity', function () {
    it('refuses more than the shortage on the target date, counting other open requests', function () {
        $slot = F::slot(10);
        F::fill($slot, 6);
        F::approved($slot, ['quantity' => 3]);

        expect(manErrors(fn () => F::draft($slot, ['quantity' => 2])))->toContain('quantity')->and(F::draft($slot, ['quantity' => 1])->exists)->toBeTrue();
    });

    it('looks at the shortage on the target date, not today', function () {
        $slot = F::slot(2);
        F::fill($slot, 2, ['end_date' => AssignmentFixtures::day(10)]);

        expect(manErrors(fn () => F::draft($slot, ['target_date' => AssignmentFixtures::day(10)])))->toContain('quantity')
            ->and(F::draft($slot, ['target_date' => AssignmentFixtures::day(11)])->exists)->toBeTrue();
    });

    it('lets only a MAN.review holder exceed it, with a reason, including when there is no quota', function (?int $quota) {
        $slot = F::slot($quota);
        $over = ['quantity' => 3];
        $why = ['overfill_reason' => 'Lonjakan musiman'];

        expect(manErrors(fn () => F::draft($slot, $over)))->toContain('quantity')
            ->and(manErrors(fn () => F::draft($slot, $over + $why, F::manager())))->toContain('overfill_reason')
            ->and(manErrors(fn () => F::draft($slot, $over + ['overfill_reason' => ' '], F::reviewer())))->toContain('quantity');

        $request = F::draft($slot, $over + $why, F::reviewer());
        expect($request->overfill_reason)->toBe('Lonjakan musiman');
    })->with(['quota 1' => [1], 'no quota' => [null]]);

    it('does not keep an overfill reason that is not needed', function () {
        expect(F::draft(F::slot(10), ['overfill_reason' => 'x'], F::reviewer())->overfill_reason)->toBeNull();
    });
});

describe('approval', function () {
    it('needs a second person, then becomes approved', function () {
        $slot = F::slot(10);
        $both = F::reviewer();
        $request = F::draft($slot, [], $both);
        $approval = F::submit($request, $both);

        expect($approval->transaction_type)->toBe('man.request')->and($request->fresh()->status)->toBe('in_review')
            ->and(fn () => manDecide($approval, actor: $both))->toThrow(SelfApprovalException::class);

        manDecide($approval->fresh());
        expect($request->fresh()->status)->toBe('approved')->and($request->fresh()->approved_at)->not->toBeNull()->and(AuditLog::where('action', 'manpower.approved')->count())->toBe(1);
    });

    it('can be returned, edited, and resubmitted, or rejected', function () {
        $slot = F::slot(10);
        $creator = F::submitter();
        $request = F::draft($slot, [], $creator);
        manDecide(F::submit($request, $creator), 'return', 'Perjelas alasan');
        expect($request->fresh()->status)->toBe('returned');

        app(SaveManpowerRequest::class)->handle($creator, $request->fresh(), F::data($slot, ['reason' => 'Lebih jelas']), 'e1');
        manDecide(F::submit($request, $creator), 'reject', 'Tidak dibutuhkan');

        expect($request->fresh()->status)->toBe('rejected')
            ->and(manErrors(fn () => app(SaveManpowerRequest::class)->handle($creator, $request->fresh(), F::data($slot), 'e2')))->toContain('request');
    });

    it('rechecks the shortage when approving', function () {
        $slot = F::slot(2);
        $creator = F::manager();
        $request = F::draft($slot, ['quantity' => 2], $creator);
        $approval = F::submit($request, $creator);
        F::fill($slot, 1);

        expect(fn () => manDecide($approval))->toThrow(ValidationException::class)->and($request->fresh()->status)->toBe('in_review');
    });

    it('is only submitted by its creator with permission and scope', function () {
        $slot = F::slot(10);
        $request = F::draft($slot);

        expect(fn () => app(SubmitManpowerRequest::class)->handle(F::manager(), $request, 's1'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SubmitManpowerRequest::class)->handle(F::viewer(), $request, 's2'))->toThrow(AuthorizationException::class)
            ->and($request->fresh()->status)->toBe('draft');
    });
});

describe('cancel and close', function () {
    it('cancels a draft with a reason, and closes only an approved request', function () {
        $slot = F::slot(10);
        $actor = F::manager();
        $draft = F::draft($slot, [], $actor);
        $approved = F::approved($slot);
        $cancel = fn (ManpowerRequest $r, string $why = 'x') => app(CancelManpowerRequest::class)->handle($actor, $r->fresh(), $why, 'ca-'.uniqid());
        $close = fn (ManpowerRequest $r, $who = null, string $why = 'x') => app(CloseManpowerRequest::class)->handle($who ?? $actor, $r->fresh(), $why, 'cl-'.uniqid());

        expect(manErrors(fn () => $cancel($draft, ' ')))->toContain('reason')->and($cancel($draft)->status)->toBe('cancelled')
            ->and(manErrors(fn () => $cancel($approved)))->toContain('request')
            ->and(manErrors(fn () => $close($draft)))->toContain('request')
            ->and(fn () => $close($approved, F::submitter()))->toThrow(AuthorizationException::class)
            ->and($close($approved)->status)->toBe('closed')->and(ManpowerRequest::count())->toBe(2);
    });

    it('opens a vacancy only for an approved request that still has open seats (MAN-002)', function () {
        $slot = F::slot(10);
        $gate = app(ManpowerGate::class);
        $draft = F::draft($slot);
        $approved = F::approved($slot);

        expect(fn () => $gate->assertCanOpenVacancy($draft))->toThrow(ValidationException::class)->and($gate->assertCanOpenVacancy($approved)->is($approved))->toBeTrue();

        app(CloseManpowerRequest::class)->handle(F::manager(), $approved, 'Selesai', 'cl1');
        expect(fn () => $gate->assertCanOpenVacancy($approved->fresh()))->toThrow(ValidationException::class);
    });
});
