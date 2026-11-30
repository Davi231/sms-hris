<?php

namespace App\Modules\Form;

use Illuminate\Validation\ValidationException;

/** Isian teks bersama aksi FRM. */
final class FormText
{
    /** @param array{name?: ?string, description?: ?string} $data @return array{name: string, description: ?string} */
    public static function details(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => __('frm::frm.errors.name')]);
        }

        return ['name' => $name, 'description' => $description === '' ? null : mb_substr($description, 0, 500)];
    }

    public static function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('frm::frm.errors.reason_required')]);
        }

        return mb_substr($reason, 0, 500);
    }
}
