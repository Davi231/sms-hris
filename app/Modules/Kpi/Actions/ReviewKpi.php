<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Facades\Gate;

/** WF-KPI Review -> Final: keputusan dari halaman penilaian, lewat mesin persetujuan (tanpa self-approval; idempotensi di mesin). */
class ReviewKpi
{
    public function __construct(private readonly KpiAccess $access, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, KpiAssessment $assessment, string $decision, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?KpiAssessment
    {
        Gate::forUser($actor)->authorize('KPI.review', $assessment);
        $fresh = $assessment->fresh();
        $this->access->assertVersion($expectedVersion, $fresh);
        $approval = ApprovalRequest::query()->where('subject_type', KpiAssessment::class)->where('subject_id', $fresh->id)->where('status', 'in_review')->latest('id')->first()
            ?? KpiRules::fail('assessment', 'not_in_review');

        return $this->engine->decide($approval, $actor, $decision, $note, 'kpi.review.'.$idempotencyKey) === null ? null : $fresh->fresh();
    }
}
