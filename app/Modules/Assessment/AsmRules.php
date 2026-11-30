<?php

namespace App\Modules\Assessment;

use Illuminate\Validation\ValidationException;

final class AsmRules
{
    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('asm::asm.errors.'.$key, $replace)]);
    }
}
