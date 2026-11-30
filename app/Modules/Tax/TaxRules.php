<?php

namespace App\Modules\Tax;

use Illuminate\Validation\ValidationException;

final class TaxRules
{
    public static function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('tax::tax.errors.'.$key)]);
    }
}
