<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\AttendanceImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Preview per baris (valid atau galat dengan alasan). Tidak menulis absensi. */
class PreviewAttendanceImport
{
    public function __construct(private readonly AttendanceImport $import, private readonly AuditLogger $audit) {}

    /** @return array{rows: list<array<string, mixed>>, valid: bool, valid_count: int, hash: string} */
    public function handle(User $actor, string $content): array
    {
        if (! collect(AttendanceAccess::IMPORT)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(AttendanceAccess::IMPORT[0]);
        }

        $rows = array_map(fn (array $row) => collect($row)->except('record')->all(), $this->import->evaluate($actor, $content));
        $valid = count(array_filter($rows, fn ($r) => $r['errors'] === []));
        $hash = hash('sha256', $content);
        $this->audit->record('attendance.import.previewed', actor: $actor, metadata: ['rows' => count($rows), 'valid' => $valid, 'sha256' => $hash]);

        return ['rows' => $rows, 'valid' => $valid === count($rows), 'valid_count' => $valid, 'hash' => $hash];
    }
}
