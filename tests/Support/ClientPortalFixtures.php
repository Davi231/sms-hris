<?php

namespace Tests\Support;

use App\Models\User;

final class ClientPortalFixtures
{
    /** PIC klien. @param list<array<mixed>> $scopes */
    public static function pic(array $scopes, array $permissions = ['PORTAL.client', 'CPT.view', 'CPT.feedback']): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('pic-'.$user->id, $permissions), $scopes);

        return $user->fresh();
    }
}
