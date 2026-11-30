<?php

namespace App\Support\Locale;

use Illuminate\Http\Request;

/**
 * Menentukan locale request. Urutan (CLAUDE.md, bagian Bahasa):
 * preferensi pengguna (users.locale) -> session -> cookie -> config('app.locale').
 * Nilai di luar daftar locale yang didukung diabaikan.
 */
final class LocaleResolver
{
    /** @return list<string> */
    public function supported(): array
    {
        return array_values(config('hris.locales', ['id']));
    }

    public function isSupported(mixed $locale): bool
    {
        return is_string($locale) && in_array($locale, $this->supported(), true);
    }

    public function resolve(Request $request): string
    {
        $candidates = [
            $request->user()?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->cookie(config('hris.locale_cookie', 'locale')),
        ];

        foreach ($candidates as $candidate) {
            if ($this->isSupported($candidate)) {
                return $candidate;
            }
        }

        $default = config('app.locale');

        return $this->isSupported($default) ? $default : 'id';
    }
}
