<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\RecapReader;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ATT-005 ekspor (izin ATT.export, terpisah dari lihat; scope izin itu). Tanpa koordinat dan foto (aturan 10). Dicatat SEBELUM berkas keluar:
 * bila audit gagal ditulis, tidak ada berkas (aturan 11).
 */
class ExportAttendance
{
    public const COLUMNS = ['employee_number', 'name', 'work_date', 'site_code', 'shift_code', 'scheduled_start', 'scheduled_end', 'clock_in', 'clock_out', 'status', 'late_minutes', 'worked_minutes', 'state', 'exceptions'];

    public function __construct(private readonly RecapReader $recap, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $filter @return list<list<mixed>> baris pertama = nama kolom */
    public function handle(User $actor, array $filter): array
    {
        $days = $this->recap->rows($actor, $filter, 'ATT.export')['days'];
        $local = fn (?Carbon $at, string $zone) => $at?->copy()->setTimezone($zone)->format('Y-m-d H:i');

        $lines = array_map(function (array $day) use ($local) {
            [$record, $shift] = [$day['record'], $day['shift']];
            $zone = $record?->timezone ?? $shift->timezone;

            return array_map([Csv::class, 'cell'], [
                $day['employee']->employee_number, $day['employee']->full_name, $day['date'], $day['site']->code, $record?->shift_code ?? $shift?->shift_code,
                $local($record?->scheduled_start ?? $shift?->starts_at, $zone), $local($record?->scheduled_end ?? $shift?->ends_at, $zone),
                $local($record?->clock_in_at, $zone), $local($record?->clock_out_at, $zone), $day['status'], $day['late'], $day['worked'], $record?->state, implode(' ', $record?->exceptions ?? []),
            ]);
        }, $days);

        DB::transaction(fn () => $this->audit->record('attendance.exported', actor: $actor, critical: true, metadata: ['rows' => count($lines), 'filters' => array_filter($filter)]));

        return [self::COLUMNS, ...$lines];
    }
}
