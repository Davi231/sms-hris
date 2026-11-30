<?php

namespace App\Support\Scope;

use App\Models\User;

/** Apakah sesi ini sudah lolos tantangan MFA untuk user tersebut (L.1 langkah 1). */
interface MfaContext
{
    public function verified(User $user): bool;
}
