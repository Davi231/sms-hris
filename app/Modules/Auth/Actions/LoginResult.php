<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;

final class LoginResult
{
    private function __construct(
        public readonly string $outcome, // authenticated | mfa_required | failed | throttled
        public readonly ?User $user = null,
        public readonly int $retryMinutes = 0,
        public readonly bool $mfaEnrolled = false,
    ) {}

    public static function authenticated(User $user): self
    {
        return new self('authenticated', $user);
    }

    public static function mfaRequired(bool $enrolled): self
    {
        return new self('mfa_required', mfaEnrolled: $enrolled);
    }

    public static function failed(): self
    {
        return new self('failed');
    }

    public static function throttled(int $minutes): self
    {
        return new self('throttled', retryMinutes: max(1, $minutes));
    }
}
