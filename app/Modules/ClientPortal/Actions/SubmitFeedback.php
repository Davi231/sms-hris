<?php

namespace App\Modules\ClientPortal\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\ClientPortal\ClientScope;
use App\Modules\ClientPortal\Models\Feedback;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** CPT-004: PIC klien mengirim evaluasi layanan untuk proyek miliknya. */
class SubmitFeedback
{
    use Idempotent;

    public function __construct(private readonly ClientScope $scope, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  project_id, site_id, rating, message */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Feedback
    {
        Gate::forUser($actor)->authorize('CPT.feedback');
        $project = $this->scope->projects($actor)->firstWhere('id', (int) ($data['project_id'] ?? 0));
        abort_if($project === null, 404);
        $site = (int) ($data['site_id'] ?? 0) ?: null;
        $allowed = $this->scope->sites($actor, $project->id);

        if (($allowed !== null && ($site === null || ! in_array($site, $allowed, true))) || ($site !== null && ! Assignment::query()->where('project_id', $project->id)->where('site_id', $site)->exists())) {
            ClientScope::fail('site_id', 'site');
        }

        Gate::forUser($actor)->authorize('CPT.feedback', new SimulatedResource(['project' => [$project->id], 'site' => $site ? [$site] : []]));
        $message = trim((string) ($data['message'] ?? ''));
        $rating = trim((string) ($data['rating'] ?? ''));

        if ($message === '' || mb_strlen($message) > 2000) {
            ClientScope::fail('message', 'message');
        }

        if ($rating !== '' && ! in_array($rating, ['1', '2', '3', '4', '5'], true)) {
            ClientScope::fail('rating', 'rating');
        }

        $result = null;

        $this->once('cpt.feedback.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $project, $site, $rating, $message, &$result) {
            $result = Feedback::create(['project_id' => $project->id, 'site_id' => $site, 'user_id' => $actor->getKey(), 'rating' => $rating === '' ? null : (int) $rating, 'message' => $message]);
            $this->audit->record('client.feedback.submitted', actor: $actor, object: $result, metadata: ['project' => $project->id]);
        });

        return $result;
    }
}
