<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\KpiMath;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** KPI-004: hitung dan simpan salinan hasil. Draf revisi yang sama diperbarui; sesudah diputuskan, perhitungan membuat revisi baru. */
class CalculateKpi
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly KpiCalculator $calculator, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiAssessment $assessment, string $idempotencyKey, ?string $expectedVersion = null): ?KpiResult
    {
        Gate::forUser($actor)->authorize('KPI.calculate', $assessment);

        $result = null;

        $this->once('kpi.calculate.'.$idempotencyKey, function () use ($actor, $assessment, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment);
            $this->access->assertVersion($expectedVersion, $locked);
            $built = $this->calculator->build($locked);
            $row = $locked->latestResult();
            $values = ['lines' => $built['lines'], 'total' => $built['total'], 'formula' => KpiMath::VERSION, 'parameters' => $built['parameters'], 'calculated_by' => $actor->getKey(), 'calculated_at' => now()];

            if ($row?->status === 'draft') {
                $row->update($values);
            } else {
                $row = KpiResult::create($values + ['assessment_id' => $locked->id, 'revision' => $locked->revision + 1, 'status' => 'draft']);
            }

            $locked->update(['status' => 'calculated', 'revision' => $row->revision, 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.calculated', actor: $actor, object: $locked, version: $row->revision, metadata: ['total' => $row->total, 'formula' => $row->formula]);

            $result = $row->fresh();
        });

        return $result;
    }
}
