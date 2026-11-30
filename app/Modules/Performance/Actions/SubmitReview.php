<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** WF-PER Draft -> Submitted: Performance Admin mengirim penilaian ke reviewer (atasan dalam scope). */
class SubmitReview
{
    use Idempotent;

    public function __construct(private readonly ReviewAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, PerformanceReview $review, string $idempotencyKey, ?string $expectedVersion = null): ?PerformanceReview
    {
        Gate::forUser($actor)->authorize('PER.submit', $review);

        $result = null;

        $this->once('per.submit.'.$idempotencyKey, function () use ($actor, $review, $expectedVersion, &$result) {
            $locked = $this->access->lock($actor, $review, ['draft']);
            $this->access->assertVersion($expectedVersion, $locked);
            $version = $locked->current();

            if ($this->access->kpiStale($locked, $version)) {
                PerRules::fail('review', 'kpi_changed');
            }

            $version->update(['status' => 'submitted', 'submitted_by' => $actor->getKey(), 'submitted_at' => now(), 'contributors' => $version->withContributor($actor->getKey())]);
            $locked->update(['status' => 'submitted', 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('performance.review.submitted', actor: $actor, object: $locked, critical: true, version: $locked->revision);

            $result = $locked->fresh();
        });

        return $result;
    }
}
