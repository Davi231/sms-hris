<?php

namespace App\Modules\Offboarding;

use Illuminate\Validation\ValidationException;

class OffboardingRules
{
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('off::off.errors.'.$key, $replace)]);
    }
}
