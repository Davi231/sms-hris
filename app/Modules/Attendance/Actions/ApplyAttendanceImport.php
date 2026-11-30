<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\AttendanceImport;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan impor. Berkas diperiksa ULANG di sini. Hasilnya menunggu validasi seperti absensi biasa. Mode = parameter
 * `att.import_commit_mode` (TODO-DEC-02).
 */
class ApplyAttendanceImport
{
    use Idempotent;

    public function __construct(private readonly AttendanceImport $import, private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /** @return array{created: int, skipped: int}|null null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, string $content, string $idempotencyKey): ?array
    {
        if (! collect(AttendanceAccess::IMPORT)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(AttendanceAccess::IMPORT[0]);
        }

        $summary = null;

        $this->once('att.import.'.$idempotencyKey, function () use ($actor, $content, &$summary) {
            $numbers = array_column($this->import->parse($content), 'employee_number');
            Employee::query()->whereIn('employee_number', $numbers)->orderBy('id')->lockForUpdate()->get();

            $rows = $this->import->evaluate($actor, $content);
            $valid = array_values(array_filter($rows, fn ($r) => $r['errors'] === []));
            $mode = $this->parameters->get('att.import_commit_mode'); // TODO-DEC-02

            if ($valid === [] || ($mode === 'all_or_nothing' && count($valid) !== count($rows))) {
                throw ValidationException::withMessages(['file' => __('att::att.errors.import_invalid')]);
            }

            foreach ($valid as $row) {
                $record = AttendanceRecord::create($row['record'] + ['needs_review' => false]);

                foreach (['in' => $record->clock_in_at, 'out' => $record->clock_out_at] as $type => $at) {
                    if ($at !== null) {
                        $record->events()->create(['type' => $type, 'occurred_at' => $at, 'source' => 'import', 'actor_id' => $actor->getKey()]);
                    }
                }
            }

            $summary = ['created' => count($valid), 'skipped' => count($rows) - count($valid)];
            $this->audit->record('attendance.import.applied', actor: $actor, critical: true, metadata: $summary + ['sha256' => hash('sha256', $content), 'mode' => $mode]);
        });

        return $summary;
    }
}
