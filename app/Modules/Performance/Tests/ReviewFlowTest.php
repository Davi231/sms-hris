<?php

use App\Modules\Performance\Models\PerformanceReview;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\KpiFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\PerformanceFixtures as P;
use Tests\Support\Rbac;

/* WF-PER Draft -> Submitted -> Reviewed -> Approved -> Published; PER-001 nilai manual beralasan di atas salinan KPI Final (BR-PER); tanpa self-approval. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    P::boot();
    $this->me = P::worker();
});

afterEach(fn () => Carbon::setTestNow());

it('is created only from a final KPI, one per employee and month, with its snapshot', function () {
    $assessment = KpiFixtures::assign($this->me, KpiFixtures::template());
    expect(fn () => P::create([$assessment]))->toThrow(ValidationException::class)->and(PerformanceReview::count())->toBe(0);

    KpiFixtures::closePeriod();
    P::finalise($assessment, 80);
    $review = P::create([$assessment->fresh()]);

    expect($review->getAttribute('status'))->toBe('draft')->and($review->site_id)->toBe($this->me['slot']['site']->id)->and($review->current()->kpi_total)->toBe(80.0)
        ->and($review->current()->kpi_revision)->toBe(1)->and($review->current()->kpi_lines)->toHaveCount(1)->and($review->current()->manual_score)->toBeNull()
        ->and(fn () => P::create([$assessment->fresh()]))->toThrow(ValidationException::class)->and(PerformanceReview::count())->toBe(1);
});

it('creates several at once, or none when one is not ready', function () {
    $other = P::worker();
    $template = KpiFixtures::template();
    $ready = KpiFixtures::assign($this->me, $template);
    $notReady = KpiFixtures::assign($other, $template);
    KpiFixtures::closePeriod();
    P::finalise($ready, 90);

    expect(fn () => P::create([$ready->fresh(), $notReady]))->toThrow(ValidationException::class)->and(PerformanceReview::count())->toBe(0);
    P::finalise($notReady, 70);
    P::create([$ready->fresh(), $notReady->fresh()]);
    expect(PerformanceReview::count())->toBe(2);
});

it('needs a score within range and a reason before it goes to approval', function () {
    $review = P::create([P::finalKpi($this->me)]);
    expect(fn () => P::assess($review))->toThrow(ValidationException::class); // belum dikirim ke atasan
    P::submit($review);

    expect(fn () => P::assess($review, ['manual_score' => '']))->toThrow(ValidationException::class)
        ->and(fn () => P::assess($review, ['manual_reason' => '']))->toThrow(ValidationException::class)
        ->and(fn () => P::assess($review, ['manual_score' => '101'], false))->toThrow(ValidationException::class)
        ->and($review->fresh()->getAttribute('status'))->toBe('submitted')->and($review->current()->manual_score)->toBeNull();

    P::assess($review, ['manual_score' => '', 'manual_reason' => 'catatan awal'], false); // draf boleh belum lengkap
    expect($review->current()->manual_reason)->toBe('catatan awal')->and($review->fresh()->getAttribute('status'))->toBe('submitted');
    P::assess($review, ['manual_score' => '87,5']);
    $fresh = $review->fresh();

    expect($fresh->getAttribute('status'))->toBe('reviewed')->and($fresh->current()->manual_score)->toBe(87.5)->and($fresh->current()->kpi_total)->toBe(80.0) // tidak digabung
        ->and(AuditLog::where('action', 'performance.review.reviewed')->sole()->critical)->toBeTrue()
        ->and(DB::table('approval_requests')->where('transaction_type', 'per.review')->value('subject_label'))->not->toContain('87');
});

it('refuses approval by the reviewer, the creator, the submitter, or the assessed employee', function (string $who) {
    $actor = O::user(['PER.view', 'PER.assign', 'PER.submit', 'PER.review', 'PER.approve']);
    $assessment = P::finalKpi($this->me);
    $review = P::create([$assessment], $who === 'creator' ? $actor : null);
    P::submit($review, $who === 'submitter' ? $actor : null);
    P::assess($review, actor: $who === 'reviewer' ? $actor : null);

    if ($who === 'assessed') {
        Rbac::grant($this->me['user'], Rbac::role('self-app', ['PER.view', 'PER.approve']));
        $actor = $this->me['user'];
    }

    expect(fn () => P::decide($review, actor: $actor))->toThrow($who === 'reviewer' ? AuthorizationException::class : ValidationException::class) // pengaju review ditolak evaluator
        ->and($review->fresh()->getAttribute('status'))->toBe('reviewed')->and(DB::table('approval_requests')->where('transaction_type', 'per.review')->value('status'))->toBe('in_review');
})->with(['reviewer', 'creator', 'submitter', 'assessed']);

it('never lets anyone manage their own review', function () {
    $assessment = P::finalKpi($this->me);
    Rbac::grant($this->me['user'], Rbac::role('self-all', ['PER.view', 'PER.assign', 'PER.submit', 'PER.review', 'PER.publish']));
    $me = $this->me['user'];

    expect(fn () => P::create([$assessment], $me))->toThrow(ValidationException::class);
    $review = P::create([$assessment]);
    expect(fn () => P::submit($review, $me))->toThrow(ValidationException::class);
    P::submit($review);
    expect(fn () => P::assess($review, actor: $me))->toThrow(ValidationException::class);
    P::assess($review);
    P::decide($review);
    expect(fn () => P::publish($review, $me))->toThrow(ValidationException::class)->and($review->fresh()->getAttribute('status'))->toBe('approved');
});

it('returns to the reviewer as a new revision and keeps the old one', function () {
    $review = P::reviewed($this->me);
    expect(fn () => P::decide($review, 'return', note: ''))->toThrow(ValidationException::class);
    P::decide($review, 'return');
    $fresh = $review->fresh();
    [$one, $two] = $fresh->versions()->get()->all();

    expect([$fresh->getAttribute('status'), $fresh->revision, $one->status, $two->status])->toBe(['returned', 2, 'returned', 'returned'])
        ->and($one->isLocked())->toBeTrue()->and($one->decision_note)->toBe('Lengkapi alasan')->and($two->manual_score)->toBe(85.0)->and($two->decision_note)->toBe('Lengkapi alasan');
    P::assess($fresh, ['manual_score' => '90']);
    P::decide($fresh);

    expect($fresh->fresh()->getAttribute('status'))->toBe('approved')->and($one->fresh()->manual_score)->toBe(85.0)->and($fresh->fresh()->current()->manual_score)->toBe(90.0)
        ->and(AuditLog::where('action', 'performance.review.approved')->sole()->critical)->toBeTrue();
});
