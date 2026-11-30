<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Actions\ChangeOwnPassword;
use App\Modules\Auth\Http\Requests\ChangePasswordRequest;
use App\Modules\Auth\Support\PortalResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Profil sendiri: data akun dan ganti password. Hanya menyentuh akun yang sedang login. */
class ProfileController extends Controller
{
    public function edit(Request $request, PortalResolver $portals)
    {
        return view('auth::profile', ['user' => $request->user(), 'layout' => $portals->portalFor($request->user()) ?? 'guest']);
    }

    public function updatePassword(ChangePasswordRequest $request, ChangeOwnPassword $change): RedirectResponse
    {
        $user = $change->handle($request->user(), $request->string('current_password'), $request->string('password'), $request->session()->getId());

        // Perangkat ini tetap masuk: epoch sesi ikut diperbarui; perangkat lain (epoch lama) keluar.
        $request->session()->put('auth.epoch', $user->session_epoch);
        $request->session()->regenerate();

        return redirect()->route('profile.edit')->with('status', __('auth::auth.profile.changed'));
    }
}
