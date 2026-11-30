<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\ScoreMath;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** ASM-002: penilai yang ditugaskan mengisi nilai; kirim bila lengkap. */
class SaveAssessment
{
    use Idempotent;

    public function __construct(private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    /** @param array<int|string, mixed> $scores */
    public function handle(User $actor, Assessment $assessment, array $scores, ?string $summary, bool $send, string $idempotencyKey): ?Assessment
    {
        Gate::forUser($actor)->authorize('ASM.submit', $assessment->application);
        abort_if($assessment->evaluator_id !== $actor->getKey(), 404); // hanya penilai yang ditugaskan (BR-ASM)

        $result = null;

        $this->once('asm.save.'.$idempotencyKey, function () use ($actor, $assessment, $scores, $summary, $send, $idempotencyKey, &$result) {
            $locked = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);

            if (! in_array($locked->getAttribute('status'), Assessment::EDITABLE, true)) {
                AsmRules::fail('assessment', 'not_editable');
            }

            $criteria = $locked->template->criteria($locked->template_version)->get();
            $values = [];

            foreach ($criteria as $c) {
                $raw = str_replace(',', '.', trim((string) ($scores[$c->id] ?? '')));

                if ($raw === '') {
                    continue;
                }

                if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > $c->max_score) {
                    AsmRules::fail('scores.'.$c->id, 'score', ['max' => $c->max_score]);
                }

                $values[$c->id] = (float) $raw;
            }

            $total = ScoreMath::total($criteria, $values);

            if ($send && $total === null) {
                AsmRules::fail('assessment', 'incomplete');
            }

            $locked->update(['scores' => $values, 'total' => $total, 'summary' => mb_substr(trim((string) $summary), 0, 2000) ?: null, 'status' => 'in_progress', 'last_edited_by' => $actor->getKey()]);

            if ($send) {
                $this->engine->submit($locked, 'asm.result', $actor, 'ASM #'.$locked->id.' · '.$locked->application->reference, 'asm.engine.'.$idempotencyKey);
            }

            $this->audit->record('assessment.saved', actor: $actor, object: $locked, metadata: ['submitted' => $send]);
            $result = $locked->fresh();
        });

        return $result;
    }
}
