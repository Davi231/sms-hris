<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\BillingRules;
use App\Modules\Billing\Models\Rate;
use App\Modules\Project\Models\Project;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** BIL-001: tarif jasa baru bertanggal efektif per proyek (opsional per jabatan). */
class SaveRate
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  position_id, unit, rate, effective_from */
    public function handle(User $actor, Project $project, array $data, string $idempotencyKey): ?Rate
    {
        Gate::forUser($actor)->authorize('BIL.manage', new SimulatedResource(['project' => [$project->id]]));
        $unit = (string) ($data['unit'] ?? '');
        $date = (string) ($data['effective_from'] ?? '');
        $position = (int) ($data['position_id'] ?? 0) ?: null;
        $rate = BillingRules::money($data['rate'] ?? null, 'rate');

        if (! in_array($unit, Rate::UNITS, true)) {
            BillingRules::fail('unit', 'unit');
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            BillingRules::fail('effective_from', 'date');
        }

        $result = null;

        $this->once('bil.rate.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $project, $position, $unit, $rate, $date, &$result) {
            $result = Rate::create(['project_id' => $project->id, 'position_id' => $position, 'unit' => $unit, 'rate' => $rate, 'effective_from' => $date, 'created_by' => $actor->getKey()]);
            $this->audit->record('billing.rate.saved', actor: $actor, object: $result, critical: true, metadata: ['project' => $project->id, 'unit' => $unit, 'effective_from' => $date]);
        });

        return $result;
    }
}
