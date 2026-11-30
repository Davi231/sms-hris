<?php

namespace App\Modules\Assignment\Actions;

use App\Models\User;
use App\Modules\Assignment\AssignmentIntegrations;
use App\Modules\Assignment\AssignmentRules;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Planned → Cancelled dengan alasan. Penempatan yang sudah berjalan tidak dibatalkan (akhiri lewat tanggal selesai).
 * Membatalkan mutasi memulihkan tanggal selesai penempatan asal bila masih sah (akhirnya belum diubah lagi, proyek Aktif dan masih
 * mencakupnya, site aktif dan tertaut, tidak bentrok); bila tidak, hasilnya `restore_outcome = skipped` agar pengguna diberi tahu.
 */
class CancelAssignment
{
    use Idempotent;

    public function __construct(private readonly AssignmentRules $rules, private readonly AssignmentIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Assignment $assignment, ?string $reason, string $idempotencyKey): ?Assignment
    {
        Gate::forUser($actor)->authorize('ASN.manage', $assignment);

        if (($previous = $assignment->previous) !== null) {
            Gate::forUser($actor)->authorize('ASN.manage', $previous);
        }

        $result = null;

        $this->once('asn.cancel.'.$idempotencyKey, function () use ($actor, $assignment, $reason, &$result) {
            Employee::query()->lockForUpdate()->find($assignment->employee_id);
            $row = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $reason = AssignmentRules::reason($reason);

            if ($row->statusOn() !== 'planned') {
                throw ValidationException::withMessages(['assignment' => __('asn::asn.errors.not_planned')]);
            }

            if ($row->successors()->whereNull('cancelled_at')->exists()) {
                throw ValidationException::withMessages(['assignment' => __('asn::asn.errors.has_successor')]);
            }

            $this->integrations->assertPeriodFree($row, $row->start_date->copy()->subDay()->toDateString(), 'assignment');
            $row->fill(['cancelled_at' => now(), 'cancel_reason' => $reason, 'last_edited_by' => $actor->getKey()])->save();
            AssignmentChange::create(['assignment_id' => $row->id, 'kind' => 'cancelled', 'summary' => null, 'reason' => $reason, 'actor_id' => $actor->getKey()]);

            $outcome = $this->restore($actor, $row, $reason);
            $this->audit->record('assignment.cancelled', actor: $actor, object: $row, critical: true, metadata: ['reason' => $reason, 'restore' => $outcome]);

            $result = $row->fresh()->setAttribute('restore_outcome', $outcome);
        });

        return $result;
    }

    /** @return string|null null = bukan hasil mutasi; 'restored' | 'skipped' */
    private function restore(User $actor, Assignment $cancelled, string $reason): ?string
    {
        if ($cancelled->previous_assignment_id === null) {
            return null;
        }

        $previous = Assignment::query()->lockForUpdate()->findOrFail($cancelled->previous_assignment_id);
        $target = $cancelled->previous_end_date;

        if ($previous->cancelled_at !== null || $target === null || $previous->end_date->toDateString() !== $cancelled->start_date->copy()->subDay()->toDateString()) {
            return 'skipped';
        }

        $project = Project::query()->lockForUpdate()->findOrFail($previous->project_id);
        $site = Site::query()->lockForUpdate()->findOrFail($previous->site_id);
        $usable = $project->status === 'active' && $target->toDateString() <= $project->end_date->toDateString() && $site->status === 'active'
            && ProjectSite::query()->where('project_id', $previous->project_id)->where('site_id', $previous->site_id)->where('is_active', true)->exists();
        $before = $previous->end_date;
        $previous->end_date = $target;

        // Hari yang dipulihkan juga tidak boleh melampaui kuota (kursinya mungkin sudah diisi orang lain).
        $restored = (clone $previous)->setAttribute('start_date', $cancelled->start_date);

        if (! $usable || $this->rules->overlaps($previous, $actor) !== [] || $this->integrations->check($restored, $actor, [], null)['errors'] !== []) {
            return 'skipped';
        }

        $previous->fill(['last_edited_by' => $actor->getKey()])->save();
        AssignmentChange::create(['assignment_id' => $previous->id, 'kind' => 'restored', 'summary' => ['end_date' => ['before' => $before->toDateString(), 'after' => $target->toDateString()]], 'reason' => $reason, 'actor_id' => $actor->getKey()]);

        return 'restored';
    }
}
