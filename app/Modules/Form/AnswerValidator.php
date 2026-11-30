<?php

namespace App\Modules\Form;

use App\Modules\Form\Enums\FieldType;
use App\Modules\Form\Models\FormField;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * FRM-002: memeriksa isian terhadap definisi field satu versi. Dipakai WRK dan preview. Draf ($complete = false) hanya memeriksa yang diisi;
 * kirim juga memeriksa field wajib dan jumlah foto minimum. Isian yang tidak sah tidak ikut dalam hasil; kunci tak dikenal diabaikan.
 */
class AnswerValidator
{
    /**
     * @param  iterable<FormField>  $fields
     * @param  array<string, mixed>  $answers  kunci field => isian
     * @param  array<string, int>  $photoCounts  kunci field foto => jumlah foto yang sudah diunggah
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public function validate(iterable $fields, array $answers, array $photoCounts, bool $complete): array
    {
        $values = $errors = [];

        foreach ($fields as $field) {
            if ($field->type === FieldType::Photo) {
                $count = (int) ($photoCounts[$field->key] ?? 0);

                if ($count > $field->max_photos) {
                    $errors[$field->key] = $this->message('max_photos', $field, ['max' => $field->max_photos]);
                } elseif ($complete && $count < $field->min_photos) {
                    $errors[$field->key] = $this->message('min_photos', $field, ['min' => $field->min_photos]);
                }

                continue;
            }

            $raw = $answers[$field->key] ?? null;

            if (is_string($raw)) {
                $raw = trim($raw);
            }

            if ($raw === null || $raw === '' || $raw === []) {
                if ($complete && $field->required) {
                    $errors[$field->key] = $this->message('required', $field);
                }

                continue;
            }

            [$value, $error, $params] = $this->check($field, $raw);

            if ($error === null) {
                $values[$field->key] = $value;
            } else {
                $errors[$field->key] = $this->message($error, $field, $params);
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /** @return array{0: mixed, 1: ?string, 2: array<string, mixed>} */
    private function check(FormField $field, mixed $raw): array
    {
        $bad = fn (string $reason, array $params = []) => [null, $reason, $params];
        $options = collect($field->options ?? [])->pluck('key');

        if ($field->type === FieldType::Checklist) {
            if (! is_array($raw) || collect($raw)->contains(fn ($key) => ! is_string($key) || ! $options->contains($key))) {
                return $bad('option');
            }

            // Urutan mengikuti definisi, bukan urutan centang.
            return [$options->filter(fn (string $key) => in_array($key, $raw, true))->values()->all(), null, []];
        }

        if (! is_scalar($raw)) {
            return $bad('invalid');
        }

        $text = (string) $raw;

        if ($field->type === FieldType::Choice) {
            return $options->contains($text) ? [$text, null, []] : $bad('option');
        }

        if ($field->type === FieldType::Date) {
            try {
                $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? Carbon::createFromFormat('!Y-m-d', $text) : null;
            } catch (Throwable) {
                $date = null;
            }

            return $date?->toDateString() === $text ? [$text, null, []] : $bad('date');
        }

        if ($field->type === FieldType::Number) {
            $number = str_replace(',', '.', $text);

            if (! is_numeric($number) || abs((float) $number) >= 1e14) {
                return $bad('number');
            }

            $number = (float) $number;

            if (($field->min_value !== null && $number < $field->min_value) || ($field->max_value !== null && $number > $field->max_value)) {
                return $bad($field->min_value !== null && $number < $field->min_value ? 'below' : 'above', ['min' => $field->min_value, 'max' => $field->max_value]);
            }

            return [$number, null, []];
        }

        $limit = $field->max_length ?? FieldDefinition::MAX_TEXT;

        return mb_strlen($text) > $limit ? $bad('too_long', ['max' => $limit]) : [$text, null, []];
    }

    /** @param array<string, mixed> $params */
    private function message(string $reason, FormField $field, array $params = []): string
    {
        return __('frm::frm.answers.'.$reason, ['field' => $field->label] + $params);
    }
}
