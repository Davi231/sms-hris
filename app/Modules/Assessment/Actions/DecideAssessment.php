<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\Assessment;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** ASM-004: peninjau menetapkan Final (beserta rekomendasi) atau mengembalikan; rekomendasi tidak otomatis menerima atau menolak. */
class DecideAssessment
{
    use Idempotent;

    public function __construct(private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, Assessment $assessment, string $decision, ?string $recommendation, ?string $note, string $idempotencyKey): ?Assessment
    {
        Gate::forUser($actor)->authorize('ASM.approve', $assessment);

        $result = null;

        $this->once('asm.decide.'.$idempotencyKey, function () use ($actor, $assessment, $decision, $recommendation, $note, $idempotencyKey, &$result) {
            if ($decision === 'approve' && (! in_array($recommendation, ['recommend', 'hold', 'not_recommend'], true) || trim((string) $note) === '')) {
                AsmRules::fail('recommendation', 'recommendation');
            }

            $approval = ApprovalRequest::query()->where('subject_type', Assessment::class)->where('subject_id', $assessment->id)->where('status', 'in_review')->latest('id')->first()
                ?? AsmRules::fail('assessment', 'not_in_review');

            if ($decision === 'approve') {
                Assessment::query()->whereKey($assessment->id)->update(['recommendation' => $recommendation]);
            }

            $this->engine->decide($approval, $actor, $decision, $note, 'asm.engine.decide.'.$idempotencyKey);
            $result = $assessment->fresh();
        });

        return $result;
    }
}
