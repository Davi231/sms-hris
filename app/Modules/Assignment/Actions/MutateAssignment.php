<?php

namespace App\Modules\Assignment\Actions;

use App\Models\User;
use App\Modules\Assignment\AssignmentIntegrations;
use App\Modules\Assignment\AssignmentRules;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/**
 * ASN-002: mutasi. Penempatan asal berakhir sehari sebelum tanggal berlaku dan penempatan baru dibuat untuk employee ID yang sama, dalam satu
 * transaksi. Data sebelum tanggal berlaku tidak berubah (UAT-ASN). Butuh hak kelola atas asal DAN tujuan. Alasan wajib.
 */
class MutateAssignment
{
    use Idempotent;

    public function __construct(private readonly AssignmentRules $rules, private readonly AssignmentIntegrations $integrations, private readonly AuditLogger $audit) {}

    /** @param array{project_id?: int, site_id?: int, position_id?: int, supervisor_user_id?: ?int, location_mode?: string, start_date?: string, end_date?: string, reason?: ?string, overfill_reason?: ?string} $data */
    public function handle(User $actor, Assignment $current, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Assignment
    {
        Gate::forUser($actor)->authorize('ASN.manage', $current);
        Gate::forUser($actor)->authorize('ASN.manage', new Assignment(['project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => (int) ($data['site_id'] ?? 0)]));

        $result = null;

        $this->once('asn.mutate.'.$idempotencyKey, function () use ($actor, $current, $data, $expectedVersion, &$result) {
            Employee::query()->lockForUpdate()->find($current->employee_id);
            Project::query()->lockForUpdate()->find((int) ($data['project_id'] ?? 0));
            Site::query()->lockForUpdate()->find((int) ($data['site_id'] ?? 0)); // tidak berpacu dengan penonaktifan site
            $old = Assignment::query()->lockForUpdate()->findOrFail($current->id);
            RecordVersion::assert($expectedVersion, $old);

            $reason = AssignmentRules::reason($data['reason'] ?? null);
            $row = $this->rules->draft(['employee_id' => $old->employee_id] + $data);
            $this->rules->assertMutation($old, $row);
            $this->integrations->assertPeriodFree($old, $row->start_date->copy()->subDay()->toDateString(), 'start_date');
            $notes = $this->rules->assert($row, $actor, [$old->id], $data['overfill_reason'] ?? null);

            $before = $old->end_date;
            $after = $row->start_date->copy()->subDay();
            $old->update(['end_date' => $after, 'last_edited_by' => $actor->getKey()]);
            $row->fill(['previous_assignment_id' => $old->id, 'previous_end_date' => $before, 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()])->save();

            $closed = ['end_date' => ['before' => $before->toDateString(), 'after' => $after->toDateString()], 'next' => $row->id];
            $opened = ['employee' => $row->employee_id, 'project' => $row->project_id, 'site' => $row->site_id, 'position' => $row->position_id,
                'location_mode' => $row->location_mode, 'start_date' => $row->start_date->toDateString(), 'end_date' => $row->end_date->toDateString(), 'previous' => $old->id] + $notes;
            AssignmentChange::create(['assignment_id' => $old->id, 'kind' => 'mutated', 'summary' => $closed, 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            AssignmentChange::create(['assignment_id' => $row->id, 'kind' => 'created', 'summary' => $opened, 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('assignment.mutated', actor: $actor, object: $row, critical: true, metadata: $opened + ['reason' => $reason]);

            $result = $row->fresh();
        });

        return $result;
    }
}
