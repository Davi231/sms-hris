<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\ProjectIntegrations;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PRO-004/EX-PRO: Closing -> Closed hanya bila tidak ada penghalang (penempatan aktif, permintaan tenaga terbuka, transaksi terbuka) menurut penyedia
 * ASN/MAN; daftar penghalang disebutkan. Jenis yang belum punya penyedia = belum diketahui (bukan nol): penutupan butuh pengakuan eksplisit.
 * TODO-DEC-01: menutup dengan pengakuan saat data belum tersedia adalah kebijakan sementara; tidak ada override bila penghalang diketahui.
 */
class CloseProject
{
    use Idempotent;

    public function __construct(private readonly ProjectIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Project $project, string $reason, bool $acknowledgeUnknown, string $idempotencyKey): ?Project
    {
        Gate::forUser($actor)->authorize('PRO.manage', $project);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('pro::pro.errors.reason_required')]);
        }

        $result = null;

        $this->once('pro.close.'.$idempotencyKey, function () use ($actor, $project, $reason, $acknowledgeUnknown, &$result) {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($locked->status !== 'closing') {
                throw ValidationException::withMessages(['project' => __('pro::pro.errors.not_closing')]);
            }

            ['known' => $known, 'unknown' => $unknown] = $this->integrations->blockers($locked->id);
            $blocking = array_filter($known, fn ($items) => $items !== []);

            if ($blocking !== []) {
                $lines = [];
                foreach ($blocking as $kind => $items) {
                    $lines[] = __('pro::pro.blockers.'.$kind).': '.count($items).' ('.implode(', ', array_slice(array_column($items, 'label'), 0, 5)).')';
                }

                throw ValidationException::withMessages(['project' => __('pro::pro.errors.blocked', ['list' => implode('; ', $lines)])]);
            }

            if ($unknown !== [] && ! $acknowledgeUnknown) {
                throw ValidationException::withMessages(['project' => __('pro::pro.errors.unknown_data', ['kinds' => implode(', ', array_map(fn ($k) => __('pro::pro.blockers.'.$k), $unknown))])]);
            }

            $locked->update(['status' => 'closed', 'closed_at' => now(), 'close_reason' => mb_substr(trim($reason), 0, 500)]);
            ProjectChange::create(['project_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => 'closing', 'to' => 'closed', 'unknown_acknowledged' => $unknown], 'reason' => $locked->close_reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('project.closed', actor: $actor, object: $locked, critical: true, metadata: ['unknown_acknowledged' => $unknown]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
