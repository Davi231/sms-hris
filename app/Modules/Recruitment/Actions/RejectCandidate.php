<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Candidacies;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** ATS-002: keputusan menolak beserta alasan; penawaran yang berjalan ditarik. */
class RejectCandidate
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, ?string $reason, string $idempotencyKey): mixed
    {
        Gate::forUser($actor)->authorize('ATS.screen', $application);

        $result = null;

        $this->once('ats.reject.'.$idempotencyKey, function () use (&$result, $actor, $application, $reason) {
            $candidacy = $this->candidacies->lock($application);
            $reason = Candidacies::text($reason, 'reason');
            $candidacy->update(['outcome' => 'rejected', 'outcome_reason' => $reason]);
            $candidacy->offers()->whereIn('status', ['draft', 'returned', 'offered', 'accepted'])->update(['status' => 'withdrawn']);
            $this->candidacies->record($candidacy, $actor, 'rejected', $candidacy->stage_name, $reason);
            $this->progress->set($application, 'completed');
            $this->audit->record('recruitment.candidate.rejected', actor: $actor, object: $candidacy, critical: true);

            $result = $candidacy->fresh();
        });

        return $result;
    }
}
