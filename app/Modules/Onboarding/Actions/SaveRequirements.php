<?php

namespace App\Modules\Onboarding\Actions;

use App\Models\User;
use App\Modules\Onboarding\Models\Requirement;
use App\Modules\Onboarding\Onboarding;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Persyaratan onboarding per jenis layanan (BR-ONB). Baris: Nama | jenis | wajib(ya/tidak). */
class SaveRequirements
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, ?int $serviceTypeId, string $lines, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('ONB.update', new SimulatedResource([]));

        $result = null;

        $this->once('onb.requirements.'.$idempotencyKey, function () use ($actor, $serviceTypeId, $lines, &$result) {
            $rows = [];

            foreach (preg_split('/\r\n|\r|\n/', $lines) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $parts = array_map('trim', explode('|', $line));
                $kind = $parts[1] ?? 'manual';

                if ($parts[0] === '' || mb_strlen($parts[0]) > 150 || ! in_array($kind, Requirement::KINDS, true)) {
                    Onboarding::fail('requirements', 'requirements');
                }

                $rows[] = ['label' => $parts[0], 'kind' => $kind, 'required' => ! in_array(mb_strtolower($parts[2] ?? 'ya'), ['tidak', 'no', '0'], true)];
            }

            if ($rows === [] || count($rows) > 30) {
                Onboarding::fail('requirements', 'requirements');
            }

            Requirement::query()->where(fn ($q) => $serviceTypeId === null ? $q->whereNull('service_type_id') : $q->where('service_type_id', $serviceTypeId))->update(['is_active' => false]);

            foreach ($rows as $i => $row) {
                Requirement::create($row + ['service_type_id' => $serviceTypeId, 'position' => $i + 1, 'is_active' => true]);
            }

            $this->audit->record('onboarding.requirements.saved', actor: $actor, critical: true, metadata: ['service_type' => $serviceTypeId, 'count' => count($rows)]);
            $result = count($rows);
        });

        return $result;
    }
}
