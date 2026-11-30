<?php

namespace App\Modules\Performance;

use App\Modules\Kpi\KpiReader;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\PrivateNote;
use App\Modules\Performance\Models\ReviewVersion;

/** PER-004: membuat revisi baru dari yang berjalan (salinan KPI terbaru bila Final), tanpa menimpa yang lama. Dipanggil di dalam transaksi. */
class ReviewRevisions
{
    public function __construct(private readonly KpiReader $kpi) {}

    /** @return array<string, mixed> kolom salinan KPI @param array{result_id: int, revision: int, total: float, lines: list<array<string, mixed>>, formula: string} $kpi */
    public static function snapshot(array $kpi): array
    {
        return ['kpi_result_id' => $kpi['result_id'], 'kpi_revision' => $kpi['revision'], 'kpi_total' => $kpi['total'], 'kpi_lines' => $kpi['lines'], 'kpi_formula' => $kpi['formula']];
    }

    /** @param array<string, mixed> $extra kolom revisi baru */
    public function next(PerformanceReview $review, ReviewVersion $from, int $actorId, string $status, array $extra = []): ReviewVersion
    {
        if (! $from->isLocked()) {
            $from->lock();
        }

        $current = $this->kpi->current($review->kpi_assessment_id);
        $copy = $from->only(['kpi_result_id', 'kpi_revision', 'kpi_total', 'kpi_lines', 'kpi_formula', 'manual_score', 'manual_reason', 'feedback', 'improvement_plan',
            'evidence_path', 'evidence_mime', 'evidence_sha256', 'evidence_by', 'reviewed_by']);
        $next = ReviewVersion::create(($current === null ? $copy : self::snapshot($current) + $copy) + $extra
            + ['review_id' => $review->id, 'revision' => $from->revision + 1, 'status' => $status, 'contributors' => $from->withContributor($actorId)]);

        foreach ($from->privateNotes()->whereNotNull('note')->get() as $note) {
            PrivateNote::create(['version_id' => $next->id, 'author_id' => $note->author_id, 'note' => $note->note]);
        }

        return $next;
    }
}
