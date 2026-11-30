<?php

namespace App\Modules\Kpi;

use App\Modules\Form\Enums\FieldType;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Modules\Kpi\Models\KpiIndicator;
use Illuminate\Support\Str;

/** KPI-001: pemeriksaan satu indikator (nama, satuan, bobot, arah, sumber). */
class IndicatorDefinition
{
    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function attributes(array $data): array
    {
        $weight = KpiRules::number($data['weight'] ?? null, 'weight', 100);

        if ($weight <= 0 || round($weight, 2) !== $weight) {
            KpiRules::fail('weight', 'weight');
        }

        $direction = $data['direction'] ?? null;
        $source = $data['source'] ?? null;

        if (! in_array($direction, KpiIndicator::DIRECTIONS, true)) {
            KpiRules::fail('direction', 'required');
        }

        if (! in_array($source, KpiIndicator::SOURCES, true)) {
            KpiRules::fail('source', 'required');
        }

        $unit = trim((string) ($data['unit'] ?? ''));
        [$template, $field] = $this->reference($source, $data['form_field'] ?? null);

        return ['name' => KpiRules::text($data['name'] ?? null, 'name', 150), 'unit' => $unit === '' ? null : mb_substr($unit, 0, 30), 'weight' => $weight,
            'direction' => $direction, 'source' => $source, 'form_template_id' => $template, 'field_key' => $field];
    }

    /**
     * Pilihan sumber laporan pada formulir: "{template}" (jumlah laporan) atau "{template}:{field}" (isian angka).
     *
     * @return array{templates: array<string, string>, fields: array<string, string>}
     */
    public function choices(): array
    {
        $templates = [];
        $fields = [];

        foreach (FormTemplate::query()->where('status', '!=', 'draft')->orderBy('code')->get() as $template) {
            $versions = FormTemplateVersion::query()->where('template_id', $template->id)->where('status', 'published')->orderBy('version')->get();
            $name = $template->code.' · '.$versions->last()?->name;
            $templates[(string) $template->id] = $name;

            foreach (FormField::query()->whereIn('version_id', $versions->modelKeys())->where('type', FieldType::Number->value)->orderBy('version_id')->get() as $field) {
                $fields[$template->id.':'.$field->key] = $name.' → '.$field->label;
            }
        }

        return ['templates' => $templates, 'fields' => $fields];
    }

    /** Kunci unik dalam template (dipertahankan antar versi). @param list<string> $taken */
    public static function uniqueKey(string $name, array $taken): string
    {
        $base = mb_substr(Str::slug($name, '_') ?: 'indicator', 0, 34);
        $key = $base;

        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }

    /** @return array{0: ?int, 1: ?string} */
    private function reference(string $source, mixed $value): array
    {
        if (! in_array($source, KpiIndicator::REPORT_SOURCES, true)) {
            return [null, null];
        }

        $choices = $this->choices();
        $value = is_string($value) ? $value : '';

        if (in_array($source, KpiIndicator::FIELD_SOURCES, true)) {
            if (! array_key_exists($value, $choices['fields'])) {
                KpiRules::fail('form_field', 'number_field');
            }

            [$template, $field] = explode(':', $value, 2);

            return [(int) $template, $field];
        }

        if (! array_key_exists($value, $choices['templates'])) {
            KpiRules::fail('form_field', 'form_template');
        }

        return [(int) $value, null];
    }
}
