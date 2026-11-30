<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-PRO: Active -> Closing. Sejak saat ini proyek tidak menerima assignment baru (ProjectGate), tetapi penempatan yang ada tetap berjalan sampai diselesaikan atau dimutasi. */
class StartClosing
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Project $project, string $reason, string $idempotencyKey): ?Project
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('pro::pro.errors.reason_required')]);
        }

        $result = null;

        $this->once('pro.closing.'.$idempotencyKey, function () use ($actor, $project, $reason, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['project' => __('pro::pro.errors.not_active_to_close')]);
            }

            $locked->update(['status' => 'closing', 'closing_at' => now(), 'close_reason' => mb_substr(trim($reason), 0, 500)]);
            ProjectChange::create(['project_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => 'active', 'to' => 'closing'], 'reason' => $locked->close_reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('project.closing', actor: $actor, object: $locked, critical: true);

            $result = $locked->fresh();
        });

        return $result;
    }
}
