<?php

use App\Models\User;
use App\Modules\Auth\Actions\CreateUser;
use App\Modules\Auth\Actions\ResetUserPassword;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;

require_once __DIR__.'/helpers.php';

/*
| Akun dibuat admin dan password direset admin: password sementara tampil SEKALI, tidak disimpan/dicatat,
| wajib diganti saat login berikutnya, semua sesi dicabut. Tanpa email.
*/

function accountAdmin(array $permissions = ['AUTH.create', 'AUTH.reset_password'], array $scopes = [['company']]): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('account-admin-'.$user->id, $permissions), $scopes);

    return $user;
}

it('creates an Active account with a temporary password and no email', function () {
    Notification::fake();
    $admin = accountAdmin();

    $result = app(CreateUser::class)->handle($admin, 'Siti Aminah', 'siti@example.test', 'sms-0042', 'id', 'k1');

    $user = $result['user']->fresh();
    expect($user->status->value)->toBe('active')->and($user->must_change_password)->toBeTrue()->and($user->account_type->value)->toBe('staff')
        ->and($user->username)->toBe('sms-0042');
    expect(strlen($result['password']))->toBeGreaterThanOrEqual(8)->and(Hash::check($result['password'], $user->password))->toBeTrue()
        ->and($user->password)->not->toBe($result['password']);
    Notification::assertNothingSent();
    expect(AuditLog::where('action', 'auth.account.created')->sole()->critical)->toBeTrue();
});

it('lets the new account sign in with the temporary password and forces a change', function () {
    $admin = accountAdmin();
    $result = app(CreateUser::class)->handle($admin, 'Siti', 'siti@example.test', null, null, 'k1');
    Rbac::grant($result['user'], Rbac::role('r-siti', ['PORTAL.management']));

    $this->post(route('login.store'), ['identity' => 'siti@example.test', 'password' => $result['password']])->assertRedirect();
    $this->get(route('management.home'))->assertRedirect(route('profile.edit'));
});

it('needs AUTH.create, rejects duplicates, and creates one account per key', function () {
    $nobody = User::factory()->create();
    $admin = accountAdmin();
    $existing = authTestUser(attributes: ['username' => 'sudah-ada']);

    expect(fn () => app(CreateUser::class)->handle($nobody, 'X', 'x@example.test', null, null, 'k1'))->toThrow(AuthorizationException::class);
    expect(fn () => app(CreateUser::class)->handle($admin, 'Dobel', $existing->email, null, null, 'k2'))->toThrow(ValidationException::class);
    expect(fn () => app(CreateUser::class)->handle($admin, 'Dobel', 'baru@example.test', 'SUDAH-ADA', null, 'k3'))->toThrow(ValidationException::class);

    app(CreateUser::class)->handle($admin, 'Siti', 'siti@example.test', null, null, 'sama');
    expect(app(CreateUser::class)->handle($admin, 'Siti', 'siti@example.test', null, null, 'sama'))->toBeNull();
    expect(User::where('email', 'siti@example.test')->count())->toBe(1);
});

describe('ResetUserPassword', function () {
    it('sets a temporary password, forces a change, and revokes every session', function () {
        config(['session.driver' => 'database']);
        $admin = accountAdmin();
        $user = authTestUser();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'a', 'payload' => 'x', 'last_activity' => time()]);
        $epoch = $user->session_epoch;
        $remember = $user->remember_token;
        $oldHash = $user->password;

        $temporary = app(ResetUserPassword::class)->handle($admin, $user, 'k1');

        $fresh = $user->fresh();
        expect(strlen($temporary))->toBeGreaterThanOrEqual(8)->and(Hash::check($temporary, $fresh->password))->toBeTrue()
            ->and($fresh->password)->not->toBe($oldHash)->and($fresh->must_change_password)->toBeTrue()
            ->and($fresh->session_epoch)->toBe($epoch + 1)->and($fresh->remember_token)->not->toBe($remember);
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
        expect(AuditLog::where('action', 'auth.password.reset_by_admin')->sole()->critical)->toBeTrue();
    });

    it('never stores or logs the temporary password', function () {
        $messages = [];
        Event::listen(MessageLogged::class, function ($e) use (&$messages) {
            $messages[] = $e->message.' '.json_encode($e->context);
        });
        $admin = accountAdmin();
        $user = authTestUser();

        $temporary = app(ResetUserPassword::class)->handle($admin, $user, 'k1');

        $haystack = json_encode(AuditLog::all()->toArray()).json_encode(DB::table('users')->get()->toArray()).implode(' ', $messages);
        expect($haystack)->not->toContain($temporary);
    });

    it('is default-deny, follows scope, and refuses your own account', function () {
        $nobody = User::factory()->create();
        $siteScoped = accountAdmin(scopes: [['site', 1]]);
        $admin = accountAdmin();
        $user = authTestUser();

        expect(fn () => app(ResetUserPassword::class)->handle($nobody, $user, 'k1'))->toThrow(AuthorizationException::class);
        expect(fn () => app(ResetUserPassword::class)->handle($siteScoped, $user, 'k2'))->toThrow(AuthorizationException::class);
        expect(fn () => app(ResetUserPassword::class)->handle($admin, $admin, 'k3'))->toThrow(ValidationException::class);
        expect(Hash::check('kata-sandi-panjang-1', $user->fresh()->password))->toBeTrue();
    });

    it('only resets Active accounts and shows the password once per key', function () {
        $admin = accountAdmin();
        $inactive = authTestUser(status: 'inactive');
        $user = authTestUser();

        expect(fn () => app(ResetUserPassword::class)->handle($admin, $inactive, 'k1'))->toThrow(ValidationException::class);

        $first = app(ResetUserPassword::class)->handle($admin, $user, 'same');
        expect($first)->toBeString()->and(app(ResetUserPassword::class)->handle($admin, $user->fresh(), 'same'))->toBeNull();
    });

    it('invalidates the old password at once and forces the change on the next login', function () {
        $admin = accountAdmin();
        $user = authTestUser();
        $temporary = app(ResetUserPassword::class)->handle($admin, $user, 'k1');

        $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertSessionHasErrors('identity');
        $this->post(route('login.store'), ['identity' => $user->email, 'password' => $temporary])->assertRedirect();
        $this->get(route('management.home'))->assertRedirect(route('profile.edit'));
        $this->get(route('profile.edit'))->assertOk()->assertSee(__('auth::auth.profile.must_change'));
    });
});
