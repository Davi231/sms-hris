<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Actions\BeginMfaEnrollment;
use App\Modules\Auth\Actions\ConfirmMfaEnrollment;
use App\Modules\Auth\Actions\VerifyMfaChallenge;
use App\Modules\Auth\Http\Requests\MfaCodeRequest;
use App\Modules\Auth\Support\PendingMfaLogin;
use App\Modules\Auth\Support\PortalResolver;
use App\Modules\Auth\Support\SessionLogin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class MfaController extends Controller
{
    public function __construct(private readonly PendingMfaLogin $pending) {}

    public function challenge(): RedirectResponse|View
    {
        $user = $this->pending->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        return $user->hasConfirmedMfa() ? view('auth::mfa-challenge') : redirect()->route('mfa.setup');
    }

    public function verify(MfaCodeRequest $request, VerifyMfaChallenge $verify, SessionLogin $login, PortalResolver $portals): RedirectResponse
    {
        $user = $this->pending->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if (! $verify->handle($user, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('auth::auth.mfa.invalid_code')]);
        }

        $this->finish($user, $login);

        return redirect()->intended($portals->homeFor($user));
    }

    public function setup(BeginMfaEnrollment $begin): RedirectResponse|View
    {
        $user = $this->pending->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->hasConfirmedMfa()) {
            return redirect()->route('mfa.challenge');
        }

        return view('auth::mfa-setup', ['enrollment' => $begin->handle($user)]);
    }

    public function confirm(MfaCodeRequest $request, ConfirmMfaEnrollment $confirm, SessionLogin $login): RedirectResponse
    {
        $user = $this->pending->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $codes = $confirm->handle($user, $request->string('code'));

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => __('auth::auth.mfa.invalid_code')]);
        }

        $this->finish($user->fresh(), $login);
        session()->flash('mfa.recovery_codes', $codes);

        return redirect()->route('mfa.recovery');
    }

    /** Recovery code ditampilkan satu kali, lalu hilang dari sesi. */
    public function recovery(PortalResolver $portals)
    {
        $codes = session('mfa.recovery_codes');

        if (! $codes) {
            return redirect($portals->homeFor(Auth::user()));
        }

        return view('auth::mfa-recovery', ['codes' => $codes, 'home' => $portals->homeFor(Auth::user())]);
    }

    private function finish($user, SessionLogin $login): void
    {
        if ($this->pending->isPending()) {
            $login->complete($user, $this->pending->remember(), mfaVerified: true);
        } else {
            $login->markMfaVerified($user);
        }
    }
}
