<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** KPI-001: draf perubahan dibatalkan (versi aktif tetap dipakai). Draf pertama tidak dibuang; pensiunkan templatenya. */
class DiscardKpiDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiTemplateVersion $version, ?string $reason, string $idempotencyKey): ?KpiTemplateVersion
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.draft.discard.'.$idempotencyKey, function () use ($actor, $version, $reason, &$result) {
            [$template, $draft] = $this->lockDraft($version);

            if ($template->activeVersion() === null) {
                KpiRules::fail('draft', 'first_draft');
            }

            $reason = KpiRules::text($reason, 'reason');
            $draft->update(['status' => 'discarded', 'change_note' => $reason, 'locked_at' => now()]);
            $this->audit->record('kpi.draft.discarded', actor: $actor, object: $template, version: $draft->version, metadata: ['reason' => $reason]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
