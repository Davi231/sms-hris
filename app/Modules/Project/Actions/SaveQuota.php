<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\ProjectRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concerns\LockRows;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PRO-002: kuota per posisi (+ site) mulai tanggal efektif sebagai DRAF; berlaku setelah diajukan dan disetujui (kuota disahkan). Satu versi terbuka per
 * slot: draf/returned diubah di tempat, in_review ditolak. Kuota nol sah (MAN menampilkan N/A).
 * TODO-DEC-01: pengesahan kuota lewat approval, dan hubungan kuota "semua site" dengan kuota per site untuk jabatan yang sama (kini berdiri sendiri, tidak dijumlahkan).
 */
class SaveQuota
{
    use Idempotent;

    public function __construct(private readonly ProjectRules $rules, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Project $project, int $positionId, ?int $siteId, int $quota, string $effectiveFrom, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?ProjectQuota
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        $from = ProjectRules::date($effectiveFrom, 'effective_from');
        $slot = ProjectQuota::slotKey($positionId, $siteId);
        $result = null;

        $this->once('pro.quota.'.$idempotencyKey, function () use ($actor, $project, $positionId, $siteId, $quota, $from, $slot, $reason, $expectedVersion, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            RecordVersion::assert($expectedVersion, ProjectQuota::query()->where('project_id', $locked->id)->get());
            $versions = LockRows::byKey(ProjectQuota::query()->where('project_id', $locked->id)->where('slot_key', $slot));

            if ($versions->contains('status', 'in_review')) {
                throw ValidationException::withMessages(['quota' => __('pro::pro.errors.quota_in_review')]);
            }

            $fields = ['position_id' => $positionId, 'site_id' => $siteId, 'quota' => $quota, 'effective_from' => $from, 'change_reason' => $reason ? mb_substr(trim($reason), 0, 500) : null, 'last_edited_by' => $actor->getKey()];
            $open = $versions->first(fn ($v) => in_array($v->status, ['draft', 'returned'], true));
            $row = $open ? $open->fill($fields + ['status' => 'draft'])
                : new ProjectQuota($fields + ['project_id' => $locked->id, 'slot_key' => $slot, 'version' => (int) $versions->max('version') + 1, 'status' => 'draft', 'created_by' => $actor->getKey()]);

            $this->rules->assertQuota($row);
            $row->save();

            $this->audit->record('project.quota.saved', actor: $actor, object: $locked, critical: true, version: $row->version,
                metadata: ['position' => $positionId, 'site' => $siteId, 'quota' => $quota, 'effective_from' => $from->toDateString()]);

            $result = $row->fresh();
        });

        return $result;
    }
}
