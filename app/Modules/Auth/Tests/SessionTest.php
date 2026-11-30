<?php

require_once __DIR__.'/helpers.php';

/*
| Penyegaran sesi: akun yang dinonaktifkan atau dicabut sesinya tidak lagi bisa memakai sesi lama
| (UX-09); halaman terautentikasi tidak boleh disimpan di cache (no-store).
*/

it('signs out a user whose account became Inactive in the middle of a session', function () {
    $user = authTestUser();
    $this->actingAs($user)->get(route('management.home'))->assertOk();

    $user->forceFill(['status' => 'inactive'])->save();

    $this->actingAs($user->fresh())->get(route('management.home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('signs out a session whose epoch no longer matches', function () {
    $user = authTestUser();
    $this->actingAs($user)->withSession(['auth.epoch' => 1])->get(route('management.home'))->assertOk();

    $user->increment('session_epoch');

    $this->actingAs($user->fresh())->withSession(['auth.epoch' => 1])->get(route('management.home'))->assertRedirect(route('login'));
});

it('adopts the current epoch for a session that has none (recaller) without logging out', function () {
    $user = authTestUser();

    $this->actingAs($user)->get(route('management.home'))->assertOk();
    expect(session('auth.epoch'))->toBe($user->session_epoch);
});

it('marks authenticated pages as no-store so revoked access leaves no cache behind', function () {
    $user = authTestUser();

    $response = $this->actingAs($user)->get(route('management.home'))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('does not add no-store to public pages', function () {
    expect($this->get(route('login'))->headers->get('Cache-Control'))->not->toContain('no-store');
});
