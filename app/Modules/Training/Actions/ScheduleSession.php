<?php

namespace App\Modules\Training\Actions;

use App\Models\User;
use App\Modules\Training\Models\Course;
use App\Modules\Training\Models\Session;
use App\Modules\Training\TrainingRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Jadwalkan satu periode pelatihan. */
class ScheduleSession
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Session
    {
        Gate::forUser($actor)->authorize('TRN.manage', new SimulatedResource([]));
        $course = Course::query()->where('status', 'active')->find((int) ($data['course_id'] ?? 0)) ?? TrainingRules::fail('course_id', 'course');
        $start = TrainingRules::date($data['starts_on'] ?? null, 'starts_on');
        $end = TrainingRules::date($data['ends_on'] ?? null, 'ends_on');

        if ($end < $start) {
            TrainingRules::fail('ends_on', 'period');
        }

        $result = null;

        $this->once('trn.session.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $course, $data, $start, $end, &$result) {
            $result = Session::create(['course_id' => $course->id, 'starts_on' => $start, 'ends_on' => $end, 'location' => mb_substr(trim((string) ($data['location'] ?? '')), 0, 150) ?: null, 'created_by' => $actor->getKey()]);
            $this->audit->record('training.session.created', actor: $actor, object: $result, metadata: ['course' => $course->code]);
        });

        return $result;
    }
}
