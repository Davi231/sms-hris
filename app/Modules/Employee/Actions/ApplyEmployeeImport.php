<?php

namespace App\Modules\Employee\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Employee\EmployeeImport;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan impor sebagai employee DRAF. Berkas diperiksa ULANG di sini (data dari klien tidak dipercaya). Mode penerapan = parameter
 * `emp.import_commit_mode` (TODO-DEC-01): all_or_nothing (satu baris salah membatalkan semuanya) atau valid_only (baris valid saja).
 */
class ApplyEmployeeImport
{
    use Idempotent;

    public function __construct(
        private readonly EmployeeImport $import, private readonly CreateEmployee $create, private readonly Parameters $parameters, private readonly AuditLogger $audit,
    ) {}

    /** @return array{created: int, skipped: int}|null null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, string $content, string $format, string $idempotencyKey): ?array
    {
        Gate::forUser($actor)->authorize('EMP.import');

        $summary = null;

        $this->once('emp.import.'.$idempotencyKey, function () use ($actor, $content, $format, $idempotencyKey, &$summary) {
            $seen = [];
            $rows = [];
            foreach ($this->import->parse($content, $format) as $i => $row) {
                $rows[] = ['source' => $row] + $this->import->evaluate($actor, $row, $i + 1, $seen);
            }

            $valid = array_values(array_filter($rows, fn ($r) => $r['errors'] === []));
            $mode = $this->parameters->get('emp.import_commit_mode'); // TODO-DEC-01

            if ($valid === [] || ($mode === 'all_or_nothing' && count($valid) !== count($rows))) {
                throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_invalid')]);
            }

            DB::transaction(function () use ($actor, $valid, $idempotencyKey) {
                foreach ($valid as $row) {
                    $this->create->handle($actor, $row['data'], ['unit_id' => $row['unit_id'], 'position_id' => $row['position_id'], 'effective_from' => $row['data']['join_date'] ?? null], "import.{$idempotencyKey}.{$row['line']}");
                }
            });

            $summary = ['created' => count($valid), 'skipped' => count($rows) - count($valid)];
            $this->audit->record('employee.import.applied', actor: $actor, critical: true, metadata: $summary + ['sha256' => hash('sha256', $content), 'mode' => $mode]);
        });

        return $summary;
    }
}
