<?php

use App\Models\User;

it('stores the locale preference in session and cookie for a guest', function () {
    $this->from('/login')
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect('/login')
        ->assertSessionHas('locale', 'en')
        ->assertCookie('locale', 'en');
});

it('stores the locale preference in users.locale for a logged-in user', function () {
    $user = User::factory()->create(['locale' => null]);

    $this->actingAs($user)
        ->from('/login')
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect('/login')
        ->assertSessionHas('locale', 'en')
        ->assertCookie('locale', 'en');

    expect($user->fresh()->locale)->toBe('en');

    $this->actingAs($user->fresh())->post(route('locale.update'), ['locale' => 'id']);

    expect($user->fresh()->locale)->toBe('id');
});

it('rejects unsupported or missing locale values without changing anything', function (?string $value) {
    $user = User::factory()->create(['locale' => 'id']);

    $this->actingAs($user)
        ->from('/login')
        ->post(route('locale.update'), ['locale' => $value])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('locale')
        ->assertSessionMissing('locale')
        ->assertCookieMissing('locale');

    expect($user->fresh()->locale)->toBe('id');
})->with(['unsupported' => 'fr', 'missing' => null, 'sql-ish' => "id'; --"]);

it('keeps the choice on the next request after switching', function () {
    $this->post(route('locale.update'), ['locale' => 'en']);

    $this->get('/login')->assertSee('<html lang="en"', false)->assertSee('Sign in');
});

it('does not expose a GET endpoint for switching', function () {
    $this->get(route('locale.update'))->assertStatus(405);
});
