<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Interview;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** ATS-004: hasil atau pembatalan wawancara. */
class RecordInterview
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Interview $interview, string $status, ?string $result, string $idempotencyKey): ?Interview
    {
        Gate::forUser($actor)->authorize('ATS.schedule', $interview->candidacy->application);

        $done = null;

        $this->once('ats.interview.record.'.$idempotencyKey, function () use ($actor, $interview, $status, $result, &$done) {
            $candidacy = $this->candidacies->lock($interview->candidacy->application, false);
            $locked = Interview::query()->lockForUpdate()->findOrFail($interview->id);

            if ($locked->status !== 'scheduled' || ! in_array($status, ['done', 'cancelled'], true)) {
                Candidacies::fail('interview', 'interview_closed');
            }

            $locked->update(['status' => $status, 'result' => Candidacies::text($result, 'result', 1000)]);
            $this->candidacies->record($candidacy, $actor, 'interview', $status, $locked->result);
            $this->audit->record('recruitment.interview.recorded', actor: $actor, object: $locked, metadata: ['status' => $status]);
            $done = $locked->fresh();
        });

        return $done;
    }
}
