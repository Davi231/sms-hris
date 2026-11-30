<?php

use App\Models\User;
use Tests\Support\Rbac;

/** Pembantu test AUTH. Dimuat lewat Pest: fungsi global ber-awalan authTest*. */
function authTestUser(string $password = 'kata-sandi-panjang-1', array $permissions = ['PORTAL.management'], bool $mfaRole = false, string $status = 'active', array $attributes = []): User
{
    $user = User::factory()->create(['password' => $password, 'status' => $status] + $attributes);

    if ($permissions !== []) {
        Rbac::grant($user, Rbac::role('role-'.$user->id, $permissions, mfa: $mfaRole));
    }

    return $user->fresh();
}
