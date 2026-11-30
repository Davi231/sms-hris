<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Koreksi sesudah Final: membuka revisi baru dengan alasan. Hasil final sebelumnya terkunci dan tetap berlaku sampai revisi baru Final. */
class ReopenKpi
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiAssessment $assessment, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?KpiAssessment
    {
        Gate::forUser($actor)->authorize('KPI.calculate', $assessment);

        $result = null;

        $this->once('kpi.reopen.'.$idempotencyKey, function () use ($actor, $assessment, $reason, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment, ['final']);
            $this->access->assertVersion($expectedVersion, $locked);
            $reason = KpiRules::text($reason, 'reason');
            $locked->update(['status' => 'assigned', 'last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.assessment.reopened', actor: $actor, object: $locked, critical: true, version: $locked->revision, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
