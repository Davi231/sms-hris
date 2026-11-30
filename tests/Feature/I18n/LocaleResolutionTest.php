<?php

use App\Models\User;

/*
| Urutan: users.locale -> session -> cookie -> config('app.locale') (id).
*/

function resolvedLocale($test, string $path = '/login'): string
{
    $test->get($path);

    return app()->getLocale();
}

it('uses the config default (id) when nothing is set', function () {
    expect(resolvedLocale($this))->toBe('id');
});

it('prefers the session over the cookie', function () {
    $this->withSession(['locale' => 'en'])->withCookie('locale', 'id');

    expect(resolvedLocale($this))->toBe('en');
});

it('uses the cookie when there is no session value', function () {
    $this->withCookie('locale', 'en');

    expect(resolvedLocale($this))->toBe('en');
});

it('prefers users.locale over session and cookie', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->withSession(['locale' => 'id'])->withCookie('locale', 'id');

    expect(resolvedLocale($this))->toBe('en');
});

it('falls through to session when users.locale is null', function () {
    $user = User::factory()->create(['locale' => null]);

    $this->actingAs($user)->withSession(['locale' => 'en']);

    expect(resolvedLocale($this))->toBe('en');
});

it('ignores unsupported values at every level', function () {
    $user = User::factory()->create(['locale' => 'fr']);

    $this->actingAs($user)->withSession(['locale' => 'de'])->withCookie('locale', 'xx');

    expect(resolvedLocale($this))->toBe('id');
});

it('falls back to id when the configured default is unsupported', function () {
    config(['app.locale' => 'fr']);

    expect(resolvedLocale($this))->toBe('id');
});

it('formats dates and numbers with the resolved locale', function () {
    $this->withSession(['locale' => 'en']);
    $this->get('/login');

    expect(now()->setDate(2026, 11, 25)->translatedFormat('F'))->toBe('November');

    $this->withSession(['locale' => 'id']);
    $this->get('/login');

    expect(now()->setDate(2026, 5, 1)->translatedFormat('F'))->toBe('Mei');
});
