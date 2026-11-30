<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftImport;
use App\Modules\Shift\ShiftStore;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan impor sebagai DRAF. Berkas diperiksa ULANG di sini. Mode = parameter `shf.import_commit_mode` (TODO-DEC-02): all_or_nothing atau
 * valid_only. Baris impor setingkat jadwal individu, jadi menimpa draf yang ada pada tanggal itu.
 */
class ApplyShiftImport
{
    use Idempotent;

    public function __construct(private readonly ShiftImport $import, private readonly ShiftStore $store, private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /** @return array{created: int, skipped: int}|null null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, string $content, string $idempotencyKey): ?array
    {
        if (! collect(ShiftAccess::IMPORT)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(ShiftAccess::IMPORT[0]);
        }

        $summary = null;

        $this->once('shf.import.'.$idempotencyKey, function () use ($actor, $content, &$summary) {
            $numbers = array_column($this->import->parse($content), 'employee_number');
            Employee::query()->whereIn('employee_number', $numbers)->orderBy('id')->lockForUpdate()->get();

            $rows = $this->import->evaluate($actor, $content);
            $valid = array_values(array_filter($rows, fn ($r) => $r['errors'] === []));
            $mode = $this->parameters->get('shf.import_commit_mode'); // TODO-DEC-02

            if ($valid === [] || ($mode === 'all_or_nothing' && count($valid) !== count($rows))) {
                throw ValidationException::withMessages(['file' => __('shf::shf.errors.import_invalid')]);
            }

            foreach ($valid as $row) {
                $candidate = $row['candidate'];
                $this->store->draft($actor, $candidate, $this->store->slot($candidate->employee_id, $candidate->work_date->toDateString()));
            }

            $summary = ['created' => count($valid), 'skipped' => count($rows) - count($valid)];
            $this->audit->record('shift.import.applied', actor: $actor, critical: true, metadata: $summary + ['sha256' => hash('sha256', $content), 'mode' => $mode]);
        });

        return $summary;
    }
}
