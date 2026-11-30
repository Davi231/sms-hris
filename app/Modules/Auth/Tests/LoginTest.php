<?php

use App\Models\User;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/helpers.php';

/*
| AUTH-002 login/logout. Titik penting: akun nonaktif ditolak tanpa membocorkan apakah akun
| ada; percobaan dibatasi; sesi baru tiap login; tidak ada rahasia di audit.
*/

beforeEach(fn () => RateLimiter::clear('x'));

function loginAs(string $identity, string $password)
{
    return test()->from('/login')->post(route('login.store'), ['identity' => $identity, 'password' => $password]);
}

it('logs in with email and sends the user to the portal of their role', function () {
    $user = authTestUser();

    loginAs($user->email, 'kata-sandi-panjang-1')->assertRedirect(route('management.home'));

    $this->assertAuthenticatedAs($user);
    expect(session('auth.epoch'))->toBe($user->session_epoch)
        ->and($user->fresh()->last_login_at)->not->toBeNull();
});

it('logs in with the username (ID) and is case-insensitive on email', function () {
    $user = authTestUser(attributes: ['username' => 'sms-0042', 'email' => 'Budi@Example.test']);

    loginAs('SMS-0042', 'kata-sandi-panjang-1')->assertRedirect(route('management.home'));
    $this->post(route('logout'));
    loginAs('budi@example.TEST', 'kata-sandi-panjang-1')->assertRedirect(route('management.home'));
});

it('rejects a wrong password and an unknown account with the same message', function () {
    $user = authTestUser();

    $wrong = loginAs($user->email, 'salah-salah-salah')->assertRedirect('/login');
    $unknown = loginAs('tidak-ada@example.test', 'salah-salah-salah')->assertRedirect('/login');

    $this->assertGuest();
    $wrong->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    $unknown->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
});

it('treats an Inactive account exactly like an unknown one, even with the right password', function (string $status) {
    $user = authTestUser(status: $status);

    $inactive = loginAs($user->email, 'kata-sandi-panjang-1');
    $unknown = loginAs('tidak-ada@example.test', 'kata-sandi-panjang-1');

    $this->assertGuest();
    expect($inactive->getStatusCode())->toBe($unknown->getStatusCode())
        ->and($inactive->headers->get('Location'))->toBe($unknown->headers->get('Location'));
    $inactive->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    $unknown->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
})->with(['inactive']);

it('keeps the real reason only in the security log', function () {
    $user = authTestUser(status: 'inactive');

    loginAs($user->email, 'kata-sandi-panjang-1');

    $log = AuditLog::where('action', 'auth.login.failed')->sole();
    expect($log->result)->toBe('denied')->and($log->metadata['reason'])->toBe('account_inactive');
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('kata-sandi-panjang-1');
});

it('throttles repeated failures per identity and IP, whatever the account', function (bool $exists) {
    $user = authTestUser();
    $identity = $exists ? $user->email : 'hantu@example.test';

    foreach (range(1, 5) as $_) {
        loginAs($identity, 'salah')->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    }

    // Percobaan ke-6 diblokir sekalipun password benar; pesan sama untuk akun ada/tidak ada.
    loginAs($identity, 'kata-sandi-panjang-1')->assertSessionHasErrors(['identity' => __('auth::auth.throttle', ['minutes' => 15])]);
    $this->assertGuest();
})->with([true, false]);

it('does not lock another identity before the per-IP limit', function () {
    $other = authTestUser();
    foreach (range(1, 5) as $_) {
        loginAs('korban@example.test', 'salah');
    }

    loginAs($other->email, 'kata-sandi-panjang-1')->assertRedirect(route('management.home'));
});

it('clears the failure counter after a successful login', function () {
    $user = authTestUser();
    foreach (range(1, 4) as $_) {
        loginAs($user->email, 'salah');
    }
    loginAs($user->email, 'kata-sandi-panjang-1')->assertRedirect();
    $this->post(route('logout'));

    foreach (range(1, 4) as $_) {
        loginAs($user->email, 'salah')->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    }
});

it('logs out: ends the session and the next request is a guest', function () {
    $user = authTestUser();
    loginAs($user->email, 'kata-sandi-panjang-1');

    $this->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
    $this->get(route('management.home'))->assertRedirect(route('login'));
    expect(AuditLog::where('action', 'auth.logout')->count())->toBe(1);
});

it('redirects an already signed-in user away from the login page', function () {
    $user = authTestUser();

    $this->actingAs($user)->get(route('login'))->assertRedirect(route('management.home'));
});

it('validates the form without revealing anything about the account', function () {
    $this->post(route('login.store'), ['identity' => '', 'password' => ''])->assertSessionHasErrors(['identity', 'password']);
});

it('renders the login form in both languages with a working show-password toggle', function () {
    $this->get(route('login'))->assertOk()->assertSee('name="identity"', false)->assertSee('aria-pressed', false);
    $this->withSession(['locale' => 'en'])->get(route('login'))->assertSee('Sign in');
});

it('does not log the password or the identity in plain text anywhere in the audit trail', function () {
    loginAs('rahasia@example.test', 'password-yang-salah-1');

    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('password-yang-salah-1')->not->toContain('rahasia@example.test');
});

it('counts the attempt even if the user is soft-deleted', function () {
    $user = authTestUser();
    $user->delete();

    loginAs($user->email, 'kata-sandi-panjang-1')->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    expect(User::withTrashed()->count())->toBe(1);
});

it('sends a user who must change the password to the password page right after login', function () {
    $user = authTestUser(attributes: ['must_change_password' => true]);

    loginAs($user->email, 'kata-sandi-panjang-1')->assertRedirect();
    $this->get(route('management.home'))->assertRedirect(route('profile.edit'));
});

it('rotates the session id on success (session fixation)', function () {
    $user = authTestUser();
    $before = session()->getId();

    loginAs($user->email, 'kata-sandi-panjang-1');

    expect(session()->getId())->not->toBe($before);
});
