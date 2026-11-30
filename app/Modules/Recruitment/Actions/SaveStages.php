<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Stage;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** ATS-003: susunan tahap per jenis layanan (null = bawaan). Tahap yang dibuang dinonaktifkan. */
class SaveStages
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, ?int $serviceTypeId, string $lines, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('ATS.update', new SimulatedResource([]));

        $result = null;

        $this->once('ats.stages.'.$idempotencyKey, function () use ($actor, $serviceTypeId, $lines, &$result) {
            $names = collect(preg_split('/\r\n|\r|\n/', $lines))->map(fn (string $line) => trim($line))->filter()->unique()->values();

            if ($names->isEmpty() || $names->count() > 15 || $names->contains(fn (string $n) => mb_strlen($n) > 80)) {
                Candidacies::fail('stages', 'stages');
            }

            $existing = Stage::query()->where(fn ($q) => $serviceTypeId === null ? $q->whereNull('service_type_id') : $q->where('service_type_id', $serviceTypeId))->lockForUpdate()->get();

            foreach ($names as $i => $name) {
                $stage = $existing->firstWhere('name', $name);
                $stage ? $stage->update(['position' => $i + 1, 'is_active' => true]) : Stage::create(['service_type_id' => $serviceTypeId, 'name' => $name, 'position' => $i + 1]);
            }

            $existing->reject(fn (Stage $s) => $names->contains($s->name))->each->update(['is_active' => false]);
            $this->audit->record('recruitment.stages.saved', actor: $actor, critical: true, metadata: ['service_type' => $serviceTypeId, 'stages' => $names->all()]);
            $result = $names->count();
        });

        return $result;
    }
}
