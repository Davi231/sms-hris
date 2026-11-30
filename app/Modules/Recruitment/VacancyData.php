<?php

namespace App\Modules\Recruitment;

use App\Modules\Shift\ShiftRules;
use Illuminate\Validation\ValidationException;

/** Isian lowongan. */
final class VacancyData
{
    /** @param array<string, mixed> $data @return array<string, mixed> */
    public static function attributes(array $data, int $remaining): array
    {
        $text = function (string $key, int $max) use ($data) {
            $value = trim((string) ($data[$key] ?? ''));

            if ($value === '' || mb_strlen($value) > $max) {
                self::fail($key, 'required', ['max' => $max]);
            }

            return $value;
        };
        $quantity = (int) ($data['quantity'] ?? 0);

        if ($quantity < 1 || $quantity > $remaining) {
            self::fail('quantity', 'quantity', ['max' => $remaining]);
        }

        $opens = ShiftRules::date($data['opens_on'] ?? null, 'opens_on');
        $closes = ShiftRules::date($data['closes_on'] ?? null, 'closes_on');

        if ($closes < $opens) {
            self::fail('closes_on', 'closes_before_opens');
        }

        return ['title' => $text('title', 150), 'location' => $text('location', 150), 'description' => $text('description', 5000), 'requirements' => $text('requirements', 5000),
            'quantity' => $quantity, 'opens_on' => $opens, 'closes_on' => $closes];
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('ats::ats.errors.'.$key, $replace)]);
    }
}
