<?php

namespace App\Support\Scope;

use App\Models\User;

class SessionMfaContext implements MfaContext
{
    public const SESSION_KEY = 'auth.mfa_verified_for';

    public function verified(User $user): bool
    {
        if (! app()->bound('session.store') || ! request()->hasSession()) {
            return false;
        }

        return request()->session()->get(self::SESSION_KEY) === $user->getKey();
    }
}
