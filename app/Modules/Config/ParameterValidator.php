<?php

namespace App\Modules\Config;

use InvalidArgumentException;

/** Tipe dan rentang parameter (BR-CFG). `cast` mengubah masukan mentah (formulir/CSV) ke tipe sebenarnya; `errors` memeriksa rentang. */
class ParameterValidator
{
    public const TYPES = ['bool', 'int', 'string', 'int_list', 'int_nullable', 'string_list'];

    /** @throws InvalidArgumentException pesan sudah diterjemahkan */
    public function cast(array $definition, mixed $raw): mixed
    {
        $type = $definition['type'];

        return match ($type) {
            'bool' => $this->bool($raw),
            'int' => $this->int($raw),
            'int_nullable' => ($raw === null || (is_string($raw) && in_array(strtolower(trim($raw)), ['', 'null'], true))) ? null : $this->int($raw),
            'int_list' => $this->intList($raw),
            'string_list' => $this->stringList($raw),
            default => $this->string($raw),
        };
    }

    /** @return list<string> */
    public function errors(array $definition, mixed $value): array
    {
        $errors = [];
        $min = $definition['min'] ?? null;
        $max = $definition['max'] ?? null;
        $numbers = match ($definition['type']) {
            'int' => [$value],
            'int_nullable' => $value === null ? [] : [$value],
            'int_list' => (array) $value,
            default => [],
        };

        foreach ($numbers as $n) {
            if (($min !== null && $n < $min) || ($max !== null && $n > $max)) {
                $errors[] = __('cfg::cfg.errors.range', ['min' => $min ?? '–', 'max' => $max ?? '–']);
                break;
            }
        }

        if ($definition['type'] === 'string' && isset($definition['max']) && mb_strlen((string) $value) > $definition['max']) {
            $errors[] = __('cfg::cfg.errors.too_long', ['max' => $definition['max']]);
        }

        if (isset($definition['allowed']) && $definition['type'] === 'string_list' && array_diff((array) $value, $definition['allowed']) !== []) {
            $errors[] = __('cfg::cfg.errors.not_allowed', ['allowed' => implode(', ', $definition['allowed'])]);
        } elseif (isset($definition['allowed']) && $definition['type'] !== 'string_list' && ! in_array($value, $definition['allowed'], true)) {
            $errors[] = __('cfg::cfg.errors.not_allowed', ['allowed' => implode(', ', $definition['allowed'])]);
        }

        return $errors;
    }

    private function bool(mixed $raw): bool
    {
        $v = is_string($raw) ? strtolower(trim($raw)) : $raw;

        return match (true) {
            $v === true, $v === 1, in_array($v, ['true', '1', 'on', 'ya'], true) => true,
            $v === false, $v === 0, in_array($v, ['false', '0', 'off', 'tidak'], true) => false,
            default => throw new InvalidArgumentException(__('cfg::cfg.errors.type_bool')),
        };
    }

    private function int(mixed $raw): int
    {
        if (is_int($raw)) {
            return $raw;
        }

        if (is_string($raw) && preg_match('/^-?\d{1,12}$/', trim($raw))) {
            return (int) trim($raw);
        }

        throw new InvalidArgumentException(__('cfg::cfg.errors.type_int'));
    }

    /** @return list<int> */
    private function intList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            $raw = str_starts_with($raw, '[') ? json_decode($raw, true) : array_map('trim', explode(',', $raw));
        }

        if (! is_array($raw) || $raw === []) {
            throw new InvalidArgumentException(__('cfg::cfg.errors.type_list'));
        }

        return array_values(array_map(fn ($item) => $this->int($item), $raw));
    }

    /** @return list<string> huruf kecil, unik, tanpa kosong */
    private function stringList(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $items = array_values(array_unique(array_filter(array_map(fn ($i) => strtolower(trim((string) $i)), $items), fn ($i) => $i !== '')));

        if ($items === [] || array_filter($items, fn ($i) => ! preg_match('/^[a-z0-9]{1,10}$/', $i)) !== []) {
            throw new InvalidArgumentException(__('cfg::cfg.errors.type_string_list'));
        }

        return $items;
    }

    private function string(mixed $raw): string
    {
        if (! is_scalar($raw)) {
            throw new InvalidArgumentException(__('cfg::cfg.errors.type_string'));
        }

        return trim((string) $raw);
    }
}
