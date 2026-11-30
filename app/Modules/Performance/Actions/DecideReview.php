<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Facades\Gate;

/** PER-003 Reviewed -> Approved atau dikembalikan, lewat mesin persetujuan (tanpa self-approval; idempotensi di mesin). */
class DecideReview
{
    public function __construct(private readonly ReviewAccess $access, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, PerformanceReview $review, string $decision, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?PerformanceReview
    {
        Gate::forUser($actor)->authorize('PER.approve', $review);
        $fresh = $review->fresh();
        $this->access->assertVersion($expectedVersion, $fresh);
        $approval = ApprovalRequest::query()->where('subject_type', PerformanceReview::class)->where('subject_id', $fresh->id)->where('status', 'in_review')->latest('id')->first()
            ?? PerRules::fail('review', 'not_in_review');

        return $this->engine->decide($approval, $actor, $decision, $note, 'per.decide.'.$idempotencyKey) === null ? null : $fresh->fresh();
    }
}
