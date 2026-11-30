<?php

namespace App\Modules\Manpower\Actions;

use App\Models\User;
use App\Modules\Manpower\ManpowerAccess;
use App\Modules\Manpower\ManpowerRules;
use App\Modules\Manpower\Models\ManpowerChange;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Models\Project;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;

/**
 * MAN-004: draf permintaan pengganti (1 kursi) untuk penempatan tertaut yang berakhir atau akan berakhir. Target setelah penempatan itu selesai.
 * Kursinya pindah dari permintaan asal selama penggantian tidak ditolak atau dibatalkan. Tetap melalui approval.
 */
class CreateReplacement
{
    use Idempotent;

    public function __construct(private readonly ManpowerRules $rules, private readonly ManpowerAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{target_date?: string, reason?: string, overfill_reason?: ?string} $data */
    public function handle(User $actor, ManpowerRequest $parent, int $assignmentId, array $data, string $idempotencyKey): ?ManpowerRequest
    {
        $this->access->authorizeWrite($actor, $parent);

        $result = null;

        $this->once('man.replace.'.$idempotencyKey, function () use ($actor, $parent, $assignmentId, $data, &$result) {
            Project::query()->lockForUpdate()->find($parent->project_id);
            $origin = ManpowerRequest::query()->lockForUpdate()->findOrFail($parent->id);

            $row = new ManpowerRequest([
                'project_id' => $origin->project_id, 'site_id' => $origin->site_id, 'position_id' => $origin->position_id, 'quantity' => 1,
                'type' => 'replacement', 'parent_request_id' => $origin->id, 'replaced_assignment_id' => $assignmentId,
                'target_date' => ManpowerRules::date($data['target_date'] ?? null), 'reason' => ManpowerRules::reason($data['reason'] ?? null),
                'overfill_reason' => ($data['overfill_reason'] ?? null) ?: null, 'status' => 'draft', 'version' => 1,
                'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(),
            ]);
            $this->rules->assert($row, $actor);
            $row->save();

            $summary = ['replacement' => $row->id, 'parent' => $origin->id, 'assignment' => $assignmentId, 'target_date' => $row->target_date->toDateString()];
            ManpowerChange::create(['request_id' => $origin->id, 'kind' => 'replacement', 'summary' => $summary, 'reason' => $row->reason, 'actor_id' => $actor->getKey()]);
            ManpowerChange::create(['request_id' => $row->id, 'kind' => 'saved', 'summary' => $summary, 'reason' => $row->reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('manpower.saved', actor: $actor, object: $row, critical: true, version: 1, metadata: $summary);

            $result = $row->fresh();
        });

        return $result;
    }
}
