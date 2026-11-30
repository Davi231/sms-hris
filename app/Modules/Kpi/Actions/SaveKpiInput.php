<?php

namespace App\Modules\Kpi\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Kpi\KpiAccess;
use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiInput;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/**
 * Nilai manual (indikator bersumber manual) atau ubah skor (override), selalu beralasan dan diaudit (EX-KPI). Nilai kosong mencabut isian
 * sebelumnya. Pengisinya tidak boleh menyetujui hasil itu.
 */
class SaveKpiInput
{
    use Idempotent;

    public function __construct(private readonly KpiAccess $access, private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    private const MAX_SCORE = 100000;

    /** @param array{kind?: mixed, value?: mixed, note?: mixed} $data */
    public function handle(User $actor, KpiAssessment $assessment, KpiIndicator $indicator, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?KpiInput
    {
        Gate::forUser($actor)->authorize('KPI.calculate', $assessment);

        $result = null;

        $this->once('kpi.input.'.$idempotencyKey, function () use ($actor, $assessment, $indicator, $data, $expectedVersion, &$result) {
            $locked = $this->access->lockAssessment($actor, $assessment);
            $this->access->assertVersion($expectedVersion, $locked);
            abort_if($indicator->version_id !== $locked->template_version_id, 404);

            $kind = $data['kind'] ?? null;

            if (! in_array($kind, KpiInput::KINDS, true) || ($kind === 'actual' && $indicator->source !== 'manual')) {
                KpiRules::fail('kind', 'kind');
            }

            $cap = (float) $this->parameters->get('kpi.score_cap', $locked->period_end);
            $raw = trim((string) (is_scalar($data['value'] ?? null) ? $data['value'] : ''));
            $latest = KpiInput::query()->where('assessment_id', $locked->id)->where('indicator_id', $indicator->id)->where('kind', $kind)->orderByDesc('id')->first();

            if ($raw === '' && $latest?->value === null) {
                KpiRules::fail('value', 'number');
            }

            $value = match (true) {
                $raw === '' => null,
                $kind === 'override' => KpiRules::number($raw, 'value', $cap > 0 ? $cap : self::MAX_SCORE),
                default => KpiRules::number($raw, 'value'),
            };
            $note = KpiRules::text($data['note'] ?? null, 'note');
            $input = KpiInput::create(['assessment_id' => $locked->id, 'indicator_id' => $indicator->id, 'kind' => $kind, 'value' => $value, 'note' => $note, 'created_by' => $actor->getKey()]);
            $this->access->touch($locked, $actor);
            $this->audit->record('kpi.input.saved', actor: $actor, object: $locked, critical: true,
                metadata: ['indicator' => $indicator->key, 'kind' => $kind, 'from' => $latest?->value, 'to' => $value, 'note' => $note]);

            $result = $input;
        });

        return $result;
    }
}
