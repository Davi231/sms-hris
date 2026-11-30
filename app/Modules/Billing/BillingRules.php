<?php

namespace App\Modules\Billing;

use Illuminate\Validation\ValidationException;

class BillingRules
{
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('bil::bil.errors.'.$key, $replace)]);
    }

    public static function money(mixed $value, string $field): int
    {
        $value = trim((string) $value);

        return ctype_digit($value) && (int) $value > 0 && strlen($value) <= 13 ? (int) $value : self::fail($field, 'amount');
    }
}
