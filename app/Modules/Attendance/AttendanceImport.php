<?php

namespace App\Modules\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\ShiftReader;
use App\Modules\Shift\ShiftRules;
use App\Modules\Shift\ShiftScope;
use App\Support\Export\Csv;
use Illuminate\Validation\ValidationException;

/**
 * ATT-005 impor CSV (employee_number, work_date, clock_in, clock_out): hanya tanggal ber-shift terbit yang belum punya catatan; catatan yang
 * ada tidak ditimpa (pakai koreksi). Karyawan di luar akses tidak dibedakan dari yang tidak ada. TODO-DEC-02: format resmi.
 */
class AttendanceImport
{
    public const REQUIRED = ['employee_number', 'work_date', 'clock_in', 'clock_out'];

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftReader $shifts, private readonly AttendanceIntegrations $integrations) {}

    /** @return list<array<string, string>> */
    public function parse(string $content): array
    {
        $rows = Csv::rows($content, self::REQUIRED);

        if (is_string($rows)) {
            throw ValidationException::withMessages(['file' => __('att::att.errors.import_'.$rows, ['columns' => implode(', ', self::REQUIRED), 'max' => Csv::MAX_ROWS])]);
        }

        return $rows;
    }

    /** Memeriksa seluruh berkas tanpa menulis apa pun. @return list<array<string, mixed>> */
    public function evaluate(User $actor, string $content): array
    {
        $result = $seen = [];

        foreach ($this->parse($content) as $index => $row) {
            $item = ['line' => $index + 2, 'number' => $row['employee_number'], 'name' => null, 'date' => $row['work_date'], 'in' => $row['clock_in'], 'out' => $row['clock_out'], 'errors' => [], 'record' => null];

            try {
                $date = ShiftRules::date($row['work_date'], 'work_date');
                $employee = Employee::query()->where('employee_number', $row['employee_number'])->first();

                if ($employee === null || ! $this->scope->placements($actor, AttendanceAccess::IMPORT)->where('employee_id', $employee->id)->covering($date)->exists()) {
                    $this->fail('import_unknown');
                }

                $item['name'] = $employee->full_name;
                $key = $employee->id.':'.$date;

                if (isset($seen[$key])) {
                    $this->fail('import_duplicate', ['line' => $seen[$key]]);
                }

                $seen[$key] = $item['line'];
                $shift = $this->shifts->on($employee->id, $date);

                if ($shift?->kind !== 'shift' || ! $this->scope->apply(ShiftEntry::query(), $actor, AttendanceAccess::IMPORT)->whereKey($shift->id)->exists()) {
                    $this->fail('no_shift');
                }

                if ($this->integrations->onLeave($employee->id, $date)) {
                    $this->fail('on_leave');
                }

                if (AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->exists()) {
                    $this->fail('import_exists');
                }

                if (! LocalTime::valid($row['clock_in']) || ($row['clock_out'] !== '' && ! LocalTime::valid($row['clock_out']))) {
                    $this->fail('time');
                }

                $in = LocalTime::on($date, $row['clock_in'], $shift->timezone, $shift->starts_at);
                $out = $row['clock_out'] === '' ? null : LocalTime::after($date, $row['clock_out'], $shift->timezone, $in);

                if ($in->gt(now()) || $out?->gt(now())) {
                    $this->fail('future');
                }

                $item['record'] = [
                    'employee_id' => $employee->id, 'assignment_id' => $shift->assignment_id, 'project_id' => $shift->project_id, 'site_id' => $shift->site_id, 'work_date' => $date,
                    'shift_entry_id' => $shift->id, 'shift_code' => $shift->shift_code, 'timezone' => $shift->timezone, 'scheduled_start' => $shift->starts_at, 'scheduled_end' => $shift->ends_at,
                    'break_minutes' => $shift->break_minutes, 'clock_in_at' => $in, 'clock_out_at' => $out, 'state' => $out === null ? 'open' : 'complete', 'exceptions' => [], 'source' => 'import',
                ];
            } catch (ValidationException $e) {
                $item['errors'] = collect($e->errors())->flatten()->values()->all();
            }

            $result[] = $item;
        }

        return $result;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $reason, array $params = []): never
    {
        throw ValidationException::withMessages(['file' => __('att::att.errors.'.$reason, $params)]);
    }
}
