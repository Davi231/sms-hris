<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Kpi\IndicatorDefinition;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiTemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;

/** KPI-001: tambah atau ubah indikator pada draf. Bobot total diperiksa saat diaktifkan. */
class SaveKpiIndicator
{
    use DraftLock, Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly IndicatorDefinition $definition, private readonly AuditLogger $audit) {}

    private const MAX_INDICATORS = 30; // pagar teknis

    /** @param array<string, mixed> $data */
    public function handle(User $actor, KpiTemplateVersion $version, ?KpiIndicator $indicator, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?KpiIndicator
    {
        Gate::forUser($actor)->authorize('KPI.configure', $this->access->company());

        $result = null;

        $this->once('kpi.indicator.save.'.$idempotencyKey, function () use ($actor, $version, $indicator, $data, $expectedVersion, &$result) {
            [$template, $draft] = $this->lockDraft($version);
            $current = $indicator ? KpiIndicator::query()->where('version_id', $draft->id)->lockForUpdate()->find($indicator->id) : null;

            if ($indicator !== null) {
                if ($current === null) {
                    KpiRules::fail('draft', 'not_draft');
                }

                RecordVersion::assert($expectedVersion, $current);
            }

            $attributes = $this->definition->attributes($data);

            if ($current !== null) {
                $current->update($attributes);
            } else {
                if ($draft->indicators()->count() >= self::MAX_INDICATORS) {
                    KpiRules::fail('name', 'too_many', ['max' => self::MAX_INDICATORS]);
                }

                $taken = KpiIndicator::query()->whereIn('version_id', $template->versions()->select('id'))->pluck('key')->all();
                $current = $draft->indicators()->create($attributes + ['key' => IndicatorDefinition::uniqueKey($attributes['name'], $taken), 'position' => (int) $draft->indicators()->reorder()->max('position') + 1]);
            }

            $draft->update(['last_edited_by' => $actor->getKey()]);
            $this->audit->record('kpi.indicator.saved', actor: $actor, object: $template, version: $draft->version,
                metadata: ['indicator' => $current->key, 'weight' => $current->weight, 'direction' => $current->direction, 'source' => $current->source]);

            $result = $current->fresh();
        });

        return $result;
    }
}
