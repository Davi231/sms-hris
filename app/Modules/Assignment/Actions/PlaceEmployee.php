<?php

namespace App\Modules\Assignment\Actions;

use App\Models\User;
use App\Modules\Assignment\AssignmentRules;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/**
 * ASN-001: penempatan baru. Baris employee dikunci agar dua penempatan bersamaan tidak lolos cek bentrok; baris proyek dikunci agar tidak
 * berpacu dengan penutupan proyek. Tanpa approval orang kedua (TODO-DEC-01, keputusan pemilik proyek 2026-11-26).
 */
class PlaceEmployee
{
    use Idempotent;

    public function __construct(private readonly AssignmentRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{employee_id?: int, project_id?: int, site_id?: int, position_id?: int, supervisor_user_id?: ?int, location_mode?: string, start_date?: string, end_date?: string, reason?: ?string, overfill_reason?: ?string} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Assignment
    {
        Gate::forUser($actor)->authorize('ASN.manage', new Assignment(['project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => (int) ($data['site_id'] ?? 0)]));

        $result = null;

        $this->once('asn.place.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            Employee::query()->lockForUpdate()->find((int) ($data['employee_id'] ?? 0));
            Project::query()->lockForUpdate()->find((int) ($data['project_id'] ?? 0));
            Site::query()->lockForUpdate()->find((int) ($data['site_id'] ?? 0)); // tidak berpacu dengan penonaktifan site

            $row = $this->rules->draft($data);
            $notes = $this->rules->assert($row, $actor, [], $data['overfill_reason'] ?? null);
            $row->fill(['created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()])->save();

            $summary = ['employee' => $row->employee_id, 'project' => $row->project_id, 'site' => $row->site_id, 'position' => $row->position_id,
                'location_mode' => $row->location_mode, 'start_date' => $row->start_date->toDateString(), 'end_date' => $row->end_date->toDateString()] + $notes;
            AssignmentChange::create(['assignment_id' => $row->id, 'kind' => 'created', 'summary' => $summary, 'reason' => $row->reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('assignment.created', actor: $actor, object: $row, critical: true, metadata: $summary);

            $result = $row->fresh();
        });

        return $result;
    }
}
