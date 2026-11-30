<?php

namespace App\Modules\Form;

use App\Modules\Config\Parameters;
use App\Modules\Form\Enums\FieldType;
use App\Modules\Form\Models\FormField;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * FRM-001/002: memeriksa satu definisi field dan mengubahnya menjadi kolom. Batas panjang teks dan jumlah pilihan hanya pagar teknis;
 * jumlah foto maksimum = parameter `frm.max_photos_per_field` (TODO-DEC-03).
 */
class FieldDefinition
{
    public const MAX_TEXT = 2000;

    public const MAX_OPTIONS = 50;

    public function __construct(private readonly Parameters $parameters) {}

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function attributes(array $data, ?FormField $current = null): array
    {
        $type = FieldType::tryFrom((string) ($data['type'] ?? '')) ?? $this->fail('type', 'type');
        $label = trim((string) ($data['label'] ?? ''));

        if ($label === '' || mb_strlen($label) > 150) {
            $this->fail('label', 'label');
        }

        $help = trim((string) ($data['help'] ?? ''));

        if (mb_strlen($help) > 255) {
            $this->fail('help', 'help');
        }

        $required = filter_var($data['required'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $row = ['type' => $type, 'label' => $label, 'help' => $help === '' ? null : $help, 'required' => $required,
            'max_length' => null, 'min_value' => null, 'max_value' => null, 'options' => null, 'min_photos' => null, 'max_photos' => null];

        return match ($type) {
            FieldType::Text => ['max_length' => $this->integer($data, 'max_length', 1, self::MAX_TEXT)] + $row,
            FieldType::Number => $this->range($data) + $row,
            FieldType::Choice => ['options' => $this->options($data, 2, $current)] + $row,
            FieldType::Checklist => ['options' => $this->options($data, 1, $current)] + $row,
            FieldType::Photo => $this->photos($data, $required) + $row,
            FieldType::Date => $row,
        };
    }

    /** @param array<string, mixed> $data @return array{min_value: ?float, max_value: ?float} */
    private function range(array $data): array
    {
        $values = [];

        foreach (['min', 'max'] as $field) {
            $raw = str_replace(',', '.', trim((string) ($data[$field] ?? '')));

            if ($raw !== '' && (! is_numeric($raw) || abs((float) $raw) >= 1e14)) {
                $this->fail($field, 'number');
            }

            $values[$field] = $raw === '' ? null : (float) $raw;
        }

        if ($values['min'] !== null && $values['max'] !== null && $values['min'] > $values['max']) {
            $this->fail('max', 'range');
        }

        return ['min_value' => $values['min'], 'max_value' => $values['max']];
    }

    /** @param array<string, mixed> $data @return array{min_photos: int, max_photos: int} */
    private function photos(array $data, bool $required): array
    {
        $cap = (int) $this->parameters->get('frm.max_photos_per_field'); // TODO-DEC-03
        $max = $this->integer($data, 'max_photos', 1, $cap) ?? 1;
        $min = $this->integer($data, 'min_photos', 0, $max) ?? ($required ? 1 : 0);

        // Jumlah foto minimum hanya bermakna untuk field wajib: field opsional boleh kosong.
        if ($required ? $min < 1 : $min > 0) {
            $this->fail('min_photos', $required ? 'min_required' : 'min_optional');
        }

        return ['min_photos' => $min, 'max_photos' => $max];
    }

    /** Satu pilihan per baris. Pilihan yang labelnya sama dengan sebelumnya mempertahankan kuncinya. @return list<array{key: string, label: string}> */
    private function options(array $data, int $minimum, ?FormField $current): array
    {
        $raw = $data['options'] ?? [];
        $labels = array_values(array_filter(array_map(fn ($line) => trim((string) $line), is_array($raw) ? $raw : preg_split('/\R/', (string) $raw)), fn (string $line) => $line !== ''));
        $lower = array_map(fn (string $l) => mb_strtolower($l), $labels);

        if (count($labels) < $minimum || count($labels) > self::MAX_OPTIONS || count(array_unique($lower)) !== count($lower) || collect($labels)->contains(fn (string $l) => mb_strlen($l) > 150)) {
            $this->fail('options', 'options', ['min' => $minimum, 'max' => self::MAX_OPTIONS]);
        }

        $known = collect($current?->options ?? [])->mapWithKeys(fn (array $o) => [mb_strtolower($o['label']) => $o['key']]);
        $taken = [];

        return array_map(function (string $label) use ($known, &$taken) {
            $key = $known->get(mb_strtolower($label)) ?? self::uniqueKey($label, [...$taken, ...$known->values()->all()]);
            $taken[] = $key;

            return ['key' => $key, 'label' => $label];
        }, $labels);
    }

    /** @param list<string> $taken */
    public static function uniqueKey(string $label, array $taken): string
    {
        $base = Str::limit(Str::slug($label, '_') ?: 'field', 30, '');

        for ($i = 1, $key = $base; in_array($key, $taken, true); $key = $base.'_'.(++$i));

        return $key;
    }

    /** @param array<string, mixed> $data */
    private function integer(array $data, string $field, int $min, int $max): ?int
    {
        $raw = trim((string) ($data[$field] ?? ''));

        if ($raw === '') {
            return null;
        }

        if (! ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
            $this->fail($field, 'between', ['min' => $min, 'max' => $max]);
        }

        return (int) $raw;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('frm::frm.errors.'.$reason, $params)]);
    }
}
