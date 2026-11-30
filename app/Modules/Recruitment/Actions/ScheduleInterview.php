<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Notification\Notifier;
use App\Modules\Recruitment\Candidacies;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** ATS-004: jadwal wawancara; pelamar diberi tahu tanpa rincian. */
class ScheduleInterview
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, array $data, string $idempotencyKey): mixed
    {
        Gate::forUser($actor)->authorize('ATS.schedule', $application);

        $result = null;

        $this->once('ats.interview.'.$idempotencyKey, function () use (&$result, $actor, $application, $data) {
            $candidacy = $this->candidacies->lock($application);
            $place = Candidacies::text($data['place'] ?? null, 'place', 200);

            try {
                $at = Carbon::createFromFormat('Y-m-d\\TH:i', (string) ($data['scheduled_at'] ?? ''), BusinessDate::zone())->utc();
            } catch (Throwable) {
                Candidacies::fail('scheduled_at', 'schedule');
            }

            if ($at->lte(now())) {
                Candidacies::fail('scheduled_at', 'schedule');
            }

            $interview = $candidacy->interviews()->create(['scheduled_at' => $at, 'place' => $place, 'interviewer' => trim((string) ($data['interviewer'] ?? '')) ?: null, 'created_by' => $actor->getKey()]);
            $this->candidacies->record($candidacy, $actor, 'interview', $place);
            $this->progress->set($application, 'in_process');
            $this->audit->record('recruitment.interview.scheduled', actor: $actor, object: $interview);
            $this->notifier->notify('car.interview.scheduled', [$application->user_id], [], ['route' => 'car.applications'], 'car.interview.'.$interview->id);

            $result = $candidacy->fresh();
        });

        return $result;
    }
}
