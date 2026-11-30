<?php

namespace App\Support\Locale;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as CookieObject;

/**
 * Menyimpan pilihan bahasa: users.locale bila login; session dan cookie untuk
 * tamu, halaman Career, dan agar pilihan bertahan setelah logout.
 */
final class PersistLocalePreference
{
    public function __construct(private readonly LocaleResolver $locales) {}

    public function handle(string $locale, Session $session, ?Authenticatable $user = null): CookieObject
    {
        abort_unless($this->locales->isSupported($locale), 422);

        if ($user !== null) {
            $user->locale = $locale;
            $user->save();
        }

        $session->put('locale', $locale);

        return Cookie::make(
            config('hris.locale_cookie'),
            $locale,
            config('hris.locale_cookie_minutes'),
        );
    }
}
