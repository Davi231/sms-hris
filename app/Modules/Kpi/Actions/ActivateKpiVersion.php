<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\IndicatorDefinition;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/**
 * WF-KPI Template: draf menjadi aktif bila bobot tepat 100% (UAT-KPI). Versi aktif terkunci; penilaian lama tetap pada versinya.
 * Cukup izin KPI.configure, tanpa orang kedua (TODO-DEC-08); hasil penilaian tetap direviu orang lain.
 */
class ActivateKpiVersion
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly IndicatorDefinition $definition, private readonly AuditLogger $audit) {}

    public function handle(User $actor, KpiTemplateVersion $version, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?KpiTemplateVersion
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.activate.'.$idempotencyKey, function () use ($actor, $version, $note, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            $indicators = $draft->indicators()->get();
            RecordVersion::assert($expectedVersion, $draft, $indicators);

            if ($indicators->isEmpty()) {
                KpiRules::fail('indicators', 'no_indicators');
            }

            // Dijumlahkan dalam satuan 0,01% agar tidak terkena galat pecahan biner.
            $total = $indicators->sum(fn ($i) => (int) round($i->weight * 100));

            if ($total !== 10000) {
                KpiRules::fail('indicators', 'weight_total', ['total' => rtrim(rtrim(number_format($total / 100, 2, '.', ''), '0'), '.')]);
            }

            // Sumber diperiksa ulang: formulir yang dirujuk bisa berubah sejak indikator disimpan.
            foreach ($indicators as $i) {
                $this->definition->attributes(['name' => $i->name, 'unit' => $i->unit, 'weight' => (string) $i->weight, 'direction' => $i->direction, 'source' => $i->source,
                    'form_field' => $i->field_key === null ? (string) $i->form_template_id : $i->form_template_id.':'.$i->field_key]);
            }

            $note = KpiRules::text($note, 'reason');
            $draft->update(['status' => 'active', 'change_note' => $note, 'activated_by' => $actor->getKey(), 'activated_at' => now(), 'locked_at' => now()]);
            $template->update(['status' => 'active']);
            $this->audit->record('kpi.version.activated', actor: $actor, object: $template, critical: true, version: $draft->version,
                metadata: ['weights' => $indicators->mapWithKeys(fn ($i) => [$i->key => $i->weight])->all(), 'note' => $note]);

            $result = $draft->fresh();
        });

        return $result;
    }
}
