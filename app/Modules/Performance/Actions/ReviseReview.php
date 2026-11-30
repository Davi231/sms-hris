<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiReader;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\ReviewVersion;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Modules\Performance\ReviewRevisions;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/**
 * PER-004 / EX-PER: sengketa atau KPI yang direvisi membuka revisi baru beralasan. Revisi lama terkunci; hasil terbit tetap tampil sampai
 * revisi baru diterbitkan. Yang sedang menunggu persetujuan dikembalikan dulu oleh penyetuju.
 */
class ReviseReview
{
    use Idempotent;

    public function __construct(private readonly ReviewAccess $access, private readonly ReviewRevisions $revisions, private readonly KpiReader $kpi, private readonly AuditLogger $audit) {}

    public function handle(User $actor, PerformanceReview $review, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?ReviewVersion
    {
        Gate::forUser($actor)->authorize('PER.assign', $review);

        $result = null;

        $this->once('per.revise.'.$idempotencyKey, function () use ($actor, $review, $reason, $expectedVersion, &$result) {
            $locked = $this->access->lock($actor, $review, ['draft', 'submitted', 'returned', 'approved', 'published']);
            $this->access->assertVersion($expectedVersion, $locked);
            $version = $locked->current();

            // Yang masih berjalan hanya direvisi bila salinan KPI-nya tertinggal.
            if (! in_array($locked->getAttribute('status'), ['approved', 'published'], true) && ! $this->access->kpiStale($locked, $version)) {
                PerRules::fail('review', 'nothing_to_revise');
            }

            if ($this->kpi->current($locked->kpi_assessment_id) === null) {
                PerRules::fail('review', 'kpi_open');
            }

            $reason = PerRules::reason($reason);
            $next = $this->revisions->next($locked, $version, $actor->getKey(), 'draft', ['revision_reason' => $reason]);
            $locked->update(['status' => 'draft', 'revision' => $next->revision, 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('performance.review.revised', actor: $actor, object: $locked, critical: true, version: $next->revision, metadata: ['reason' => $reason, 'from' => $version->revision]);

            $result = $next->fresh();
        });

        return $result;
    }
}
