<?php

namespace App\Support\Audit;

/** Menyamarkan rahasia sebelum masuk log (OTP, token, password, dsb.). */
final class Redactor
{
    private const PATTERN = '/(password|passwd|token|secret|otp|code|recovery|authorization|cookie|api[_-]?key)/i';

    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::PATTERN, $key)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
