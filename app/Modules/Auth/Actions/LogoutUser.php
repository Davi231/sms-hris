<?php

namespace App\Modules\Auth\Actions;

use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;

class LogoutUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(): void
    {
        $user = Auth::user();

        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        if ($user) {
            $this->audit->record('auth.logout', actor: $user, object: $user);
        }
    }
}
