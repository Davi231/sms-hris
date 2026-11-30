<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\Assessment;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** EX-ASM: hasil Final hanya berubah lewat review ulang beralasan. */
class ReopenAssessment
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Assessment $assessment, ?string $reason, string $idempotencyKey): ?Assessment
    {
        Gate::forUser($actor)->authorize('ASM.review', new SimulatedResource($assessment->scopeAttributes()));

        $result = null;

        $this->once('asm.reopen.'.$idempotencyKey, function () use ($actor, $assessment, $reason, &$result) {
            $locked = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);

            if ($locked->getAttribute('status') !== 'final' || trim((string) $reason) === '') {
                AsmRules::fail('reason', 'reopen');
            }

            $locked->update(['status' => 'returned', 'decision_note' => mb_substr(trim((string) $reason), 0, 500), 'recommendation' => null]);
            $this->audit->record('assessment.result.reopened', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason, 'total' => $locked->total]);
            $result = $locked->fresh();
        });

        return $result;
    }
}
