<?php

namespace App\Modules\Benefit;

use Illuminate\Validation\ValidationException;

final class BenefitRules
{
    public static function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('ben::ben.errors.'.$key)]);
    }

    public static function number(mixed $value, string $field, float $max): float
    {
        $text = str_replace(',', '.', trim((string) (is_scalar($value) ? $value : '')));
        $text = $text === '' ? '0' : $text;

        if (! is_numeric($text) || (float) $text < 0 || (float) $text > $max) {
            self::fail($field, 'number');
        }

        return (float) $text;
    }
}
