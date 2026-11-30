<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** KPI-001: hapus indikator dari draf (versi aktif tidak berubah). */
class RemoveKpiIndicator
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiIndicator $indicator, string $idempotencyKey): ?KpiTemplateVersion
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.indicator.remove.'.$idempotencyKey, function () use ($actor, $indicator, &$result) {
            [$template, $draft] = $this->lockDraft($indicator->version);
            $current = KpiIndicator::query()->where('version_id', $draft->id)->lockForUpdate()->find($indicator->id) ?? KpiRules::fail('draft', 'not_draft');
            $current->delete(); // hanya pada draf: belum pernah dipakai penilaian
            $draft->update(['last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.indicator.removed', actor: $actor, object: $template, version: $draft->version, metadata: ['indicator' => $current->key]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
