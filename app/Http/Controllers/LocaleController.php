<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use App\Support\Locale\PersistLocalePreference;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    public function __invoke(UpdateLocaleRequest $request, PersistLocalePreference $persist): RedirectResponse
    {
        $cookie = $persist->handle(
            $request->validated('locale'),
            $request->session(),
            $request->user(),
        );

        return redirect()->back(fallback: '/')->withCookie($cookie);
    }
}
