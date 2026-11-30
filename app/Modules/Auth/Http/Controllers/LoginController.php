<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Actions\AuthenticateUser;
use App\Modules\Auth\Actions\LogoutUser;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Support\PortalResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth::login');
    }

    public function store(LoginRequest $request, AuthenticateUser $authenticate, PortalResolver $portals): RedirectResponse
    {
        $result = $authenticate->handle($request->string('identity'), $request->string('password'), $request->boolean('remember'), $request->ip());

        return match ($result->outcome) {
            'authenticated' => redirect()->intended($portals->homeFor($result->user)),
            'mfa_required' => redirect()->route($result->mfaEnrolled ? 'mfa.challenge' : 'mfa.setup'),
            'throttled' => throw ValidationException::withMessages(['identity' => __('auth::auth.throttle', ['minutes' => $result->retryMinutes])]),
            default => throw ValidationException::withMessages(['identity' => __('auth::auth.failed')]),
        };
    }

    public function destroy(LogoutUser $logout): RedirectResponse
    {
        $logout->handle();

        return redirect()->route('login');
    }

    public function noAccess()
    {
        return view('auth::no-access');
    }
}
