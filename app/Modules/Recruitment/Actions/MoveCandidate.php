<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Candidacies;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** ATS-003: pindah tahap dengan alasan; riwayat tercatat. */
class MoveCandidate
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, int $stageId, ?string $reason, string $idempotencyKey): mixed
    {
        Gate::forUser($actor)->authorize('ATS.screen', $application);

        $result = null;

        $this->once('ats.move.'.$idempotencyKey, function () use (&$result, $actor, $application, $stageId, $reason) {
            $candidacy = $this->candidacies->lock($application);
            $reason = Candidacies::text($reason, 'reason');
            $stage = $this->candidacies->stages($candidacy->vacancy)->firstWhere('id', $stageId) ?? Candidacies::fail('stage_id', 'stage');
            $from = $candidacy->stage_name;
            $candidacy->update(['stage_id' => $stage->id, 'stage_name' => $stage->name]);
            $this->candidacies->record($candidacy, $actor, 'moved', ($from ?? '-').' → '.$stage->name, $reason);
            $this->progress->set($application, 'in_process');
            $this->audit->record('recruitment.candidate.moved', actor: $actor, object: $candidacy, metadata: ['from' => $from, 'to' => $stage->name]);

            $result = $candidacy->fresh();
        });

        return $result;
    }
}
