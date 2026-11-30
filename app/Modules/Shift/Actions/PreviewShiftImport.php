<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Preview per baris (valid atau galat dengan alasan). Tidak menulis jadwal. */
class PreviewShiftImport
{
    public function __construct(private readonly ShiftImport $import, private readonly AuditLogger $audit) {}

    /** @return array{rows: list<array<string, mixed>>, valid: bool, valid_count: int, hash: string} */
    public function handle(User $actor, string $content): array
    {
        if (! collect(ShiftAccess::IMPORT)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(ShiftAccess::IMPORT[0]);
        }

        $rows = array_map(fn (array $row) => collect($row)->except('candidate')->all(), $this->import->evaluate($actor, $content));
        $valid = count(array_filter($rows, fn ($r) => $r['errors'] === []));
        $hash = hash('sha256', $content);
        $this->audit->record('shift.import.previewed', actor: $actor, metadata: ['rows' => count($rows), 'valid' => $valid, 'sha256' => $hash]);

        return ['rows' => $rows, 'valid' => $valid === count($rows), 'valid_count' => $valid, 'hash' => $hash];
    }
}
