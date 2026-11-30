<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTarget;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** KPI-002: target baru bertanggal efektif (versi baru, versi lama tetap). Hanya selama belum diajukan; hasil final periode lama tidak tersentuh (UAT-KPI). */
class ChangeKpiTarget
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{value?: mixed, effective_from?: mixed, reason?: mixed} $data */
    public function handle(User $actor, KpiAssessment $assessment, KpiIndicator $indicator, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?KpiTarget
    {
        Gate::forUser($actor)->authorize('KPI.assign', $assessment);

        $result = null;

        $this->once('kpi.target.'.$idempotencyKey, function () use ($actor, $assessment, $indicator, $data, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment);
            $this->access->assertVersion($expectedVersion, $locked);
            abort_if($indicator->version_id !== $locked->template_version_id, 404);

            $value = KpiRules::number($data['value'] ?? null, 'value');
            $effective = ShiftRules::date($data['effective_from'] ?? null, 'effective_from');
            $latest = KpiTarget::query()->where('assessment_id', $locked->id)->where('indicator_id', $indicator->id)->orderByDesc('version')->firstOrFail();

            if ($effective > $locked->period_end->toDateString()) {
                KpiRules::fail('effective_from', 'effective_after_period');
            }

            if ($effective < $latest->effective_from->toDateString()) {
                KpiRules::fail('effective_from', 'effective_before_latest');
            }

            $reason = KpiRules::text($data['reason'] ?? null, 'reason');
            $target = KpiTarget::create(['assessment_id' => $locked->id, 'indicator_id' => $indicator->id, 'version' => $latest->version + 1, 'value' => $value, 'effective_from' => $effective,
                'reason' => $reason, 'created_by' => $actor->getKey()]);
            $this->access->touch($locked, $actor);
            $this->audit->record('kpi.target.changed', actor: $actor, object: $locked, critical: true, version: $target->version,
                metadata: ['indicator' => $indicator->key, 'from' => $latest->value, 'to' => $value, 'effective_from' => $effective, 'reason' => $reason]);

            $result = $target;
        });

        return $result;
    }
}
