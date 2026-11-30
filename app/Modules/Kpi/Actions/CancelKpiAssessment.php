<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Penetapan keliru dibatalkan (baris tetap ada); hanya yang belum pernah Final. Sesudahnya bulan itu dapat ditetapkan ulang. */
class CancelKpiAssessment
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiAssessment $assessment, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?KpiAssessment
    {
        Gate::forUser($actor)->authorize('KPI.assign', $assessment);

        $result = null;

        $this->once('kpi.cancel.'.$idempotencyKey, function () use ($actor, $assessment, $reason, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment);
            $this->access->assertVersion($expectedVersion, $locked);

            if (KpiResult::query()->where('assessment_id', $locked->id)->where('status', 'final')->exists()) {
                KpiRules::fail('assessment', 'has_final');
            }

            $reason = KpiRules::text($reason, 'reason');
            $locked->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.assessment.cancelled', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
