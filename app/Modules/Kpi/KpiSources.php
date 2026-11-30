<?php

namespace App\Modules\Kpi;

use App\Modules\Attendance\AttendanceSummaryReader;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Work\WorkReportReader;

/**
 * KPI-003: nilai aktual dari data yang tervalidasi. Laporan: hanya yang disetujui. Selama masih ada laporan atau absensi yang menunggu keputusan
 * pada periode itu, sumbernya belum final (EX-KPI). Tidak ada data = null dengan alasan, bukan nol.
 */
class KpiSources
{
    public function __construct(private readonly WorkReportReader $reports, private readonly AttendanceSummaryReader $attendance) {}

    /** @return array{actual: ?float, reason: ?string, detail: array<string, mixed>} */
    public function actual(KpiIndicator $indicator, int $employeeId, string $from, string $to): array
    {
        return in_array($indicator->source, KpiIndicator::REPORT_SOURCES, true)
            ? $this->fromReports($indicator, $employeeId, $from, $to)
            : $this->fromAttendance($indicator->source, $employeeId, $from, $to);
    }

    /** @return array{actual: ?float, reason: ?string, detail: array<string, mixed>} */
    private function fromReports(KpiIndicator $indicator, int $employeeId, string $from, string $to): array
    {
        $rows = $this->reports->approved([$employeeId], $from, $to)->where('template_id', $indicator->form_template_id)->values();
        $pending = $this->reports->pending([$employeeId], $indicator->form_template_id, $from, $to);

        if ($indicator->source === 'report_count') {
            $values = $rows->mapWithKeys(fn (array $row) => [$row['report_id'] => 1]);
        } else {
            $values = $rows->mapWithKeys(fn (array $row) => [$row['report_id'] => $row['answers'][$indicator->field_key] ?? null])
                ->filter(fn ($value) => is_numeric($value))->map(fn ($value) => (float) $value);
        }

        $detail = ['approved' => $rows->count(), 'pending' => $pending, 'values' => $values->map(fn ($value, $id) => ['report' => $id, 'value' => $value])->values()->all()];

        if ($pending > 0) {
            return ['actual' => null, 'reason' => 'source_pending', 'detail' => $detail];
        }

        if ($values->isEmpty()) {
            return ['actual' => null, 'reason' => 'no_data', 'detail' => $detail];
        }

        $actual = $indicator->source === 'report_avg' ? $values->avg() : $values->sum();

        return ['actual' => round((float) $actual, 4), 'reason' => null, 'detail' => $detail];
    }

    /** @return array{actual: ?float, reason: ?string, detail: array<string, mixed>} */
    private function fromAttendance(string $source, int $employeeId, string $from, string $to): array
    {
        $summary = $this->attendance->summary($employeeId, $from, $to);

        if ($summary['pending'] > 0) {
            return ['actual' => null, 'reason' => 'source_pending', 'detail' => $summary];
        }

        $attended = $summary['present'] + $summary['late'];
        [$part, $whole] = $source === 'ontime_rate' ? [$summary['present'], $attended] : [$attended, $attended + $summary['absent']];

        return $whole === 0 ? ['actual' => null, 'reason' => 'no_data', 'detail' => $summary]
            : ['actual' => round($part / $whole * 100, 4), 'reason' => null, 'detail' => $summary];
    }
}
