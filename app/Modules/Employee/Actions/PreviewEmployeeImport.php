<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** EMP-003: preview per baris (valid atau galat dengan alasan). Tidak menulis data employee; NIK hanya tampil dimasking. */
class PreviewEmployeeImport
{
    public function __construct(private readonly EmployeeImport $import, private readonly AuditLogger $audit) {}

    /** @return array{rows: list<array<string, mixed>>, valid: bool, valid_count: int, hash: string} */
    public function handle(User $actor, string $content, string $format): array
    {
        Gate::forUser($actor)->authorize('EMP.import');

        $seen = [];
        $rows = [];
        foreach ($this->import->parse($content, $format) as $i => $row) {
            $evaluated = $this->import->evaluate($actor, $row, $i + 1, $seen);
            unset($evaluated['data']); // data ternormalisasi memuat NIK penuh: tidak ikut ke hasil preview
            $rows[] = $evaluated;
        }

        $validCount = count(array_filter($rows, fn ($r) => $r['errors'] === []));
        $hash = hash('sha256', $content);
        $this->audit->record('employee.import.previewed', actor: $actor, critical: false, metadata: ['rows' => count($rows), 'valid' => $validCount, 'sha256' => $hash]);

        return ['rows' => $rows, 'valid' => $validCount === count($rows), 'valid_count' => $validCount, 'hash' => $hash];
    }
}
