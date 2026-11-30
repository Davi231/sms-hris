<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** KPI-001: versi draf baru, disalin dari versi aktif terakhir (kunci indikator dipertahankan). */
class StartKpiDraft
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiTemplate $template, string $idempotencyKey): ?KpiTemplateVersion
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.draft.start.'.$idempotencyKey, function () use ($actor, $template, &$result) {
            $locked = $this->lockTemplate($template->id);

            if ($locked->status === 'retired') {
                KpiRules::fail('template', 'retired');
            }

            if ($locked->draft() !== null) {
                KpiRules::fail('template', 'draft_exists');
            }

            $source = $locked->activeVersion() ?? $locked->versions()->reorder()->orderByDesc('version')->firstOrFail();
            $draft = $locked->versions()->create(['version' => (int) $locked->versions()->max('version') + 1, 'status' => 'draft', 'name' => $source->name, 'description' => $source->description,
                'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);

            if ($source->status === 'active') {
                $source->indicators->each(fn (KpiIndicator $i) => $draft->indicators()->create($i->only(['key', 'name', 'unit', 'weight', 'direction', 'source', 'form_template_id', 'field_key', 'position'])));
            }

            $this->audit->record('kpi.draft.created', actor: $actor, object: $locked, version: $draft->version, metadata: ['from' => $source->version]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
