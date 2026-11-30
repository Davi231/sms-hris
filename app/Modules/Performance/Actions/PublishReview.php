<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Notification\Notifier;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/**
 * PER-003 Approved -> Published: baru sesudah ini karyawan melihat hasilnya (UAT-PER). Revisi terkunci; notifikasi tanpa angka (aturan 10).
 */
class PublishReview
{
    use Idempotent;

    public function __construct(private readonly ReviewAccess $access, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public function handle(User $actor, PerformanceReview $review, string $idempotencyKey, ?string $expectedVersion = null): ?PerformanceReview
    {
        Gate::forUser($actor)->authorize('PER.publish', $review);

        $result = null;

        $this->once('per.publish.'.$idempotencyKey, function () use ($actor, $review, $expectedVersion, &$result) {
            $locked = $this->access->lock($actor, $review, ['approved']);
            $this->access->assertVersion($expectedVersion, $locked);
            $version = $locked->current();

            if ($this->access->kpiStale($locked, $version)) {
                PerRules::fail('review', 'kpi_changed');
            }

            $version->update(['status' => 'published', 'published_by' => $actor->getKey(), 'published_at' => now(), 'locked_at' => now()]);
            $locked->update(['status' => 'published', 'published_revision' => $version->revision, 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('performance.review.published', actor: $actor, object: $locked, critical: true, version: $version->revision);

            if ($locked->employee->user_id !== null) {
                $this->notifier->notify('per.review.published', [$locked->employee->user_id], [], ['route' => 'per.mine'], 'per.published.'.$version->id);
            }

            $result = $locked->fresh();
        });

        return $result;
    }
}
