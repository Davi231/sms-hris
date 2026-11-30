<?php

namespace Tests\Support;

use Illuminate\Support\Arr;

/**
 * Pemeriksa guard 7: paritas terjemahan id/en. Root berisi {id,en}/*.php dan {id,en}.json.
 * Dipakai untuk lang/ aplikasi dan app/Modules/<Modul>/lang.
 */
final class TranslationParity
{
    /** @return list<string> daftar masalah; kosong = lolos */
    public static function problems(string $root): array
    {
        $problems = [];

        foreach (['id', 'en'] as $locale) {
            if (! is_dir("{$root}/{$locale}") && ! is_file("{$root}/{$locale}.json")) {
                $problems[] = "{$root}: bahasa {$locale} tidak ada";
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        $files = array_unique(array_merge(self::phpFiles("{$root}/id"), self::phpFiles("{$root}/en")));

        foreach ($files as $file) {
            $id = self::load("{$root}/id/{$file}");
            $en = self::load("{$root}/en/{$file}");

            array_push($problems, ...self::compare($file, $id, $en));
        }

        if (is_file("{$root}/id.json") || is_file("{$root}/en.json")) {
            array_push($problems, ...self::compare(
                'json',
                self::loadJson("{$root}/id.json"),
                self::loadJson("{$root}/en.json"),
            ));
        }

        return $problems;
    }

    /** @return list<string> */
    private static function compare(string $name, ?array $id, ?array $en): array
    {
        if ($id === null || $en === null) {
            return ["{$name}: file ada di ".($id === null ? 'en' : 'id').' tetapi tidak di '.($id === null ? 'id' : 'en')];
        }

        $problems = [];
        $idDot = Arr::dot($id);
        $enDot = Arr::dot($en);

        foreach (array_diff_key($idDot, $enDot) as $key => $_) {
            $problems[] = "{$name}: kunci '{$key}' ada di id, tidak ada di en";
        }

        foreach (array_diff_key($enDot, $idDot) as $key => $_) {
            $problems[] = "{$name}: kunci '{$key}' ada di en, tidak ada di id";
        }

        foreach (['id' => $idDot, 'en' => $enDot] as $locale => $dot) {
            foreach ($dot as $key => $value) {
                if (is_string($value) && trim($value) === '') {
                    $problems[] = "{$name}: kunci '{$key}' kosong di {$locale}";
                }
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private static function phpFiles(string $dir): array
    {
        return array_map('basename', glob("{$dir}/*.php") ?: []);
    }

    private static function load(string $path): ?array
    {
        return is_file($path) ? require $path : null;
    }

    private static function loadJson(string $path): ?array
    {
        return is_file($path) ? json_decode(file_get_contents($path), true) : null;
    }
}
