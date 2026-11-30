<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Candidacies;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Talent pool (FR-11): kandidat ditolak diproses ulang dengan alasan. */
class ReopenCandidate
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, ?string $reason, string $idempotencyKey): mixed
    {
        Gate::forUser($actor)->authorize('ATS.screen', $application);

        $result = null;

        $this->once('ats.reopen.'.$idempotencyKey, function () use (&$result, $actor, $application, $reason) {
            $candidacy = $this->candidacies->lock($application, false);
            $reason = Candidacies::text($reason, 'reason');

            if ($candidacy->outcome !== 'rejected') {
                Candidacies::fail('candidate', 'not_rejected');
            }

            $candidacy->update(['outcome' => null, 'outcome_reason' => null]);
            $this->candidacies->record($candidacy, $actor, 'reopened', $candidacy->stage_name, $reason);
            $this->progress->set($application, 'in_process');
            $this->audit->record('recruitment.candidate.reopened', actor: $actor, object: $candidacy, critical: true);

            $result = $candidacy->fresh();
        });

        return $result;
    }
}
