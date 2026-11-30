<?php

namespace App\Modules\Work;

use App\Modules\Work\Models\WorkReport;
use Illuminate\Support\Collection;

/** Pintu baca untuk KPI: hanya laporan DISETUJUI, dengan versi template dan isian revisi yang disetujui (UAT-WRK). */
class WorkReportReader
{
    /**
     * @param  iterable<int>  $employeeIds
     * @return Collection<int, array{report_id: int, employee_id: int, date: string, template_id: int, template_version_id: int, answers: array<string, mixed>}>
     */
    public function approved(iterable $employeeIds, string $from, string $to): Collection
    {
        return WorkReport::query()->whereIn('employee_id', collect($employeeIds)->all())->where('status', 'approved')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->orderBy('work_date')->orderBy('id')->get()
            ->map(fn (WorkReport $r) => ['report_id' => $r->id, 'employee_id' => $r->employee_id, 'date' => $r->work_date->toDateString(), 'template_id' => $r->template_id,
                'template_version_id' => $r->template_version_id, 'answers' => $r->current()->answers]);
    }

    /**
     * Laporan yang sudah dikirim tetapi belum diputuskan (menunggu review atau dikembalikan): sumber belum final untuk KPI. Draf bukan laporan.
     *
     * @param  iterable<int>  $employeeIds
     */
    public function pending(iterable $employeeIds, int $templateId, string $from, string $to): int
    {
        return WorkReport::query()->whereIn('employee_id', collect($employeeIds)->all())->where('template_id', $templateId)->whereIn('status', ['in_review', 'returned'])
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->count();
    }
}
