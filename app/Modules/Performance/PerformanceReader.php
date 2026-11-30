<?php

namespace App\Modules\Performance;

use App\Modules\Performance\Models\PerformanceReview;
use Illuminate\Support\Collection;

/**
 * Pintu baca untuk modul lain: hanya hasil yang SUDAH terbit. Insentif belum ada (aturannya belum disetujui, TODO-DEC-03);
 * penilaian tidak pernah memotong gaji (aturan 12).
 */
class PerformanceReader
{
    /**
     * @param  iterable<int>  $employeeIds
     * @return Collection<int, array{review_id: int, employee_id: int, period: string, revision: int, kpi_total: float, manual_score: float, published_at: string}>
     */
    public function published(iterable $employeeIds, string $period): Collection
    {
        return PerformanceReview::query()->whereIn('employee_id', collect($employeeIds)->all())->where('period', $period)->whereNotNull('published_revision')->orderBy('id')->get()
            ->map(function (PerformanceReview $review) {
                $version = $review->publishedVersion();

                return ['review_id' => $review->id, 'employee_id' => $review->employee_id, 'period' => $review->period, 'revision' => $version->revision, 'kpi_total' => $version->kpi_total,
                    'manual_score' => $version->manual_score, 'published_at' => $version->published_at->toIso8601String()];
            });
    }
}
