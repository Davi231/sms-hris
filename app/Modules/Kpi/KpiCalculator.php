<?php

namespace App\Modules\Kpi;

use App\Modules\Config\Parameters;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiIndicator;
use App\Modules\Kpi\Models\KpiInput;
use App\Support\Time\BusinessDate;

/** KPI-004: menyusun baris hasil dari target efektif, data sumber, dan isian manual. Tidak menulis apa pun. */
class KpiCalculator
{
    public function __construct(private readonly KpiSources $sources, private readonly Parameters $parameters) {}

    /** @return array{lines: list<array<string, mixed>>, total: ?float, parameters: array<string, mixed>} */
    public function build(KpiAssessment $assessment): array
    {
        $indicators = KpiIndicator::query()->where('version_id', $assessment->template_version_id)->orderBy('position')->orderBy('id')->get();
        $targets = $assessment->effectiveTargets();
        // Baris terbaru per indikator dan jenis; yang dicabut (value null) tidak berlaku.
        $inputs = KpiInput::query()->where('assessment_id', $assessment->id)->orderBy('id')->get()->keyBy(fn (KpiInput $i) => $i->indicator_id.':'.$i->kind)
            ->reject(fn (KpiInput $i) => $i->value === null);
        $cap = (float) $this->parameters->get('kpi.score_cap', $assessment->period_end);
        $open = $assessment->period_end->toDateString() >= BusinessDate::today();
        $lines = [];

        foreach ($indicators as $indicator) {
            $target = $targets[$indicator->id] ?? null;
            $manual = $inputs->get($indicator->id.':actual');
            $override = $inputs->get($indicator->id.':override');
            $source = $indicator->source === 'manual'
                ? ['actual' => $manual?->value, 'reason' => $manual === null ? 'no_data' : null, 'detail' => []]
                : $this->sources->actual($indicator, $assessment->employee_id, $assessment->period_start->toDateString(), $assessment->period_end->toDateString());
            $math = KpiMath::score($indicator->direction, $source['actual'], $target?->value, $cap);
            // Alasan dari sumber (menunggu keputusan) lebih berguna daripada "tidak ada data" dari rumus.
            $computed = $math['score'];
            $reason = $source['reason'] ?? $math['reason'];
            $score = $source['reason'] === null ? $computed : null;

            if ($override !== null) {
                [$score, $reason] = [$override->value, null];
            }

            // Periode belum selesai mengalahkan semuanya, termasuk ubah skor.
            if ($open) {
                [$score, $reason] = [null, 'period_open'];
            }

            $lines[] = [
                'indicator_id' => $indicator->id, 'key' => $indicator->key, 'name' => $indicator->name, 'unit' => $indicator->unit, 'weight' => $indicator->weight,
                'direction' => $indicator->direction, 'source' => $indicator->source, 'form_template_id' => $indicator->form_template_id, 'field_key' => $indicator->field_key,
                'target' => $target?->value, 'target_version' => $target?->version, 'target_effective' => $target?->effective_from->toDateString(), 'target_by' => $target?->created_by,
                'actual' => $source['actual'], 'detail' => $source['detail'],
                'manual' => $indicator->source === 'manual' && $manual !== null ? ['id' => $manual->id, 'note' => $manual->note, 'by' => $manual->created_by] : null,
                'override' => $override === null ? null : ['id' => $override->id, 'score' => $override->value, 'note' => $override->note, 'by' => $override->created_by],
                'computed' => $computed, 'score' => $score, 'reason' => $reason,
            ];
        }

        return ['lines' => $lines, 'total' => KpiMath::total($lines), 'parameters' => ['score_cap' => $cap]];
    }

    /**
     * Sidik isi hasil, tidak terpengaruh urutan kunci JSON (MySQL mengurutkan ulang) atau bentuk angka (84 vs 84.0).
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public static function fingerprint(array $lines, ?float $total): string
    {
        $normalize = function ($value) use (&$normalize) {
            if (is_array($value)) {
                ksort($value);

                return array_map($normalize, $value);
            }

            return is_int($value) || is_float($value) ? number_format((float) $value, 4, '.', '') : $value;
        };

        return hash('sha256', serialize([$normalize($lines), $normalize($total)]));
    }
}
