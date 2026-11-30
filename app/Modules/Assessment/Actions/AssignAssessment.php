<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\AsmRules;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Modules\Career\Models\Application;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** Menugaskan penilai pada kandidat; penilai harus berizin menilai kandidat itu. */
class AssignAssessment
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, AssessmentTemplate $template, User $evaluator, string $idempotencyKey): ?Assessment
    {
        Gate::forUser($actor)->authorize('ASM.create', $application);

        $result = null;

        $this->once('asm.assign.'.$idempotencyKey, function () use ($actor, $application, $template, $evaluator, &$result) {
            if ($template->status !== 'active') {
                AsmRules::fail('template_id', 'template');
            }

            if ($application->getAttribute('status') === 'withdrawn') {
                AsmRules::fail('assessment', 'withdrawn');
            }

            if (! Gate::forUser($evaluator)->allows('ASM.submit', $application)) {
                AsmRules::fail('evaluator_id', 'evaluator');
            }

            try {
                $assessment = Assessment::create(['application_id' => $application->id, 'template_id' => $template->id, 'template_version' => $template->current_version, 'evaluator_id' => $evaluator->id,
                    'status' => 'assigned', 'scores' => [], 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            } catch (UniqueConstraintViolationException) {
                AsmRules::fail('evaluator_id', 'assigned');
            }

            $this->audit->record('assessment.assigned', actor: $actor, object: $assessment, metadata: ['evaluator' => $evaluator->id]);
            $result = $assessment;
        });

        return $result;
    }
}
