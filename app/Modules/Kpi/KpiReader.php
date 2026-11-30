<?php

namespace App\Modules\Kpi;

use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use Illuminate\Support\Collection;

/**
 * Pintu baca untuk PER: hasil FINAL terakhir per penilaian. Revisi yang sedang dikerjakan tidak menggantikan hasil final sebelumnya.
 * Tidak ada jalur ke payroll: KPI tidak memotong gaji (aturan 12).
 */
class KpiReader
{
    /**
     * @param  iterable<int>  $employeeIds
     * @return Collection<int, array{assessment_id: int, employee_id: int, period: string, revision: int, total: float, lines: list<array<string, mixed>>, formula: string}>
     */
    public function final(iterable $employeeIds, string $period): Collection
    {
        $assessments = KpiAssessment::query()->whereIn('employee_id', collect($employeeIds)->all())->where('period', $period)->where('status', '!=', 'cancelled')->get()->keyBy('id');

        return KpiResult::query()->whereIn('assessment_id', $assessments->keys())->where('status', 'final')->orderBy('revision')->get()->keyBy('assessment_id')->values()
            ->map(fn (KpiResult $r) => ['assessment_id' => $r->assessment_id, 'employee_id' => $assessments[$r->assessment_id]->employee_id, 'period' => $period, 'revision' => $r->revision,
                'total' => $r->total, 'lines' => $r->lines, 'formula' => $r->formula]);
    }

    /**
     * Hasil Final yang sedang berlaku untuk satu penilaian; null bila belum pernah Final atau sedang direvisi.
     *
     * @return array{result_id: int, revision: int, total: float, lines: list<array<string, mixed>>, formula: string}|null
     */
    public function current(int $assessmentId): ?array
    {
        if (! KpiAssessment::query()->whereKey($assessmentId)->where('status', 'final')->exists()) {
            return null;
        }

        $result = KpiResult::query()->where('assessment_id', $assessmentId)->where('status', 'final')->orderByDesc('revision')->first();

        return $result === null ? null : ['result_id' => $result->id, 'revision' => $result->revision, 'total' => $result->total, 'lines' => $result->lines, 'formula' => $result->formula];
    }
}
