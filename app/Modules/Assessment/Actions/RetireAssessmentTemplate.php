<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Rubrik dinonaktifkan; penilaian lama tetap. */
class RetireAssessmentTemplate
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, AssessmentTemplate $template, string $idempotencyKey): ?AssessmentTemplate
    {
        Gate::forUser($actor)->authorize('ASM.update', new SimulatedResource([]));

        $result = null;

        $this->once('asm.retire.'.$idempotencyKey, function () use ($actor, $template, &$result) {
            $template->update(['status' => 'retired']);
            $this->audit->record('assessment.template.retired', actor: $actor, object: $template, critical: true);
            $result = $template->fresh();
        });

        return $result;
    }
}
