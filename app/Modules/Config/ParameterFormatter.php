<?php

namespace App\Modules\Config;

use Illuminate\Support\Facades\Lang;

/** Tampilan nilai dan label parameter (teks UI lewat terjemahan, bukan di kode). */
class ParameterFormatter
{
    public static function label(string $key): string
    {
        return Lang::has("cfg::cfg.params.{$key}.label") ? __("cfg::cfg.params.{$key}.label") : $key;
    }

    public static function impact(string $key): ?string
    {
        return Lang::has("cfg::cfg.params.{$key}.impact") ? __("cfg::cfg.params.{$key}.impact") : null;
    }

    public static function display(array $definition, mixed $value): string
    {
        return match (true) {
            $value === null => __('cfg::cfg.ui.unlimited'),
            is_bool($value) => $value ? __('cfg::cfg.ui.yes') : __('cfg::cfg.ui.no'),
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }

    /** Nilai awal kolom isian formulir. */
    public static function input(array $definition, mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }
}
