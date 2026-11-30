<?php

use App\Models\User;
use Tests\Support\Forms;
use Tests\Support\Rbac;

/* Setiap portal harus punya tombol Keluar (sebelumnya Management dan Employee tidak punya sama sekali). */

function signedIn(string $permission, array $scope = [['company']]): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('out-'.$user->id, [$permission]), $scope);

    return $user->fresh();
}

it('signs out from the profile page of every portal', function (?string $permission) {
    $this->actingAs($permission === null ? User::factory()->create()->fresh() : signedIn($permission));

    Forms::ok($this, '/profile', '/logout');
    $this->assertGuest();
})->with(['management' => 'PORTAL.management', 'employee' => 'PORTAL.employee', 'client' => 'PORTAL.client', 'without a portal' => null]);

it('offers sign out in the Management top bar', function () {
    $user = signedIn('PORTAL.management');

    $this->actingAs($user)->get(route('inbox.index'))->assertOk()
        ->assertSee('action="'.route('logout').'"', false)->assertSee(__('auth::auth.logout'))->assertSee('href="'.route('profile.edit').'"', false);
});

it('offers sign out to an employee who still has a temporary password', function () {
    $user = signedIn('PORTAL.employee', [['own']]);
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('action="'.route('logout').'"', false);
});
