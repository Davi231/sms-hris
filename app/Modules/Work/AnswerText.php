<?php

namespace App\Modules\Work;

use App\Modules\Form\Enums\FieldType;
use App\Modules\Form\Models\FormField;
use App\Support\Locale\DateText;

/** Isian sebagai teks (rincian dan ekspor): label pilihan, bukan kunci; kosong ditulis "–". */
final class AnswerText
{
    public static function of(FormField $field, mixed $value, int $photos = 0): string
    {
        if ($field->type === FieldType::Photo) {
            return __('wrk::wrk.ui.photo_count', ['count' => $photos]);
        }

        if ($value === null || $value === '' || $value === []) {
            return '–';
        }

        $labels = collect($field->options ?? [])->pluck('label', 'key');

        return match ($field->type) {
            FieldType::Choice => (string) $labels->get($value, $value),
            FieldType::Checklist => collect((array) $value)->map(fn (string $key) => $labels->get($key, $key))->implode(', '),
            FieldType::Date => (string) DateText::date((string) $value),
            default => (string) $value,
        };
    }
}
