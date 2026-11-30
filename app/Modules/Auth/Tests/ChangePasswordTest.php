<?php

use App\Modules\Auth\Actions\ChangeOwnPassword;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/helpers.php';

/*
| Ganti password sendiri (Profil): butuh password lama, minimum 8 karakter (TODO-DEC-08),
| mencabut sesi lain, dan membersihkan wajib-ganti.
*/

function changePassword(string $current, string $new, ?string $confirm = null)
{
    return test()->from('/profile')->post(route('profile.password'), ['current_password' => $current, 'password' => $new, 'password_confirmation' => $confirm ?? $new]);
}

it('requires the current password', function () {
    $user = authTestUser();
    $this->actingAs($user);

    changePassword('salah-salah-1', 'password-baru-123')->assertSessionHasErrors('current_password');

    expect(Hash::check('kata-sandi-panjang-1', $user->fresh()->password))->toBeTrue();
});

it('applies the minimum of 8 characters and refuses reusing the old password', function () {
    $user = authTestUser();
    $this->actingAs($user);

    changePassword('kata-sandi-panjang-1', 'pendek7')->assertSessionHasErrors('password');
    changePassword('kata-sandi-panjang-1', 'kata-sandi-panjang-1')->assertSessionHasErrors('password');
    changePassword('kata-sandi-panjang-1', 'delapan88')->assertSessionHasNoErrors();
    expect(Hash::check('delapan88', $user->fresh()->password))->toBeTrue();
});

it('changes the password, clears the forced change and revokes the OTHER sessions', function () {
    config(['session.driver' => 'database']);
    $user = authTestUser(attributes: ['must_change_password' => true]);
    DB::table('sessions')->insert([
        ['id' => 'laptop', 'user_id' => $user->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'a', 'payload' => 'x', 'last_activity' => time()],
        ['id' => 'phone', 'user_id' => $user->id, 'ip_address' => '2.2.2.2', 'user_agent' => 'b', 'payload' => 'x', 'last_activity' => time()],
    ]);
    $epoch = $user->session_epoch;
    $remember = $user->remember_token;

    app(ChangeOwnPassword::class)->handle($user, 'kata-sandi-panjang-1', 'password-baru-123', keepSessionId: 'laptop');

    $fresh = $user->fresh();
    expect($fresh->must_change_password)->toBeFalse()->and($fresh->password_changed_at)->not->toBeNull()
        ->and($fresh->session_epoch)->toBe($epoch + 1)->and($fresh->remember_token)->not->toBe($remember);
    expect(DB::table('sessions')->pluck('id')->all())->toBe(['laptop']);
    expect(AuditLog::where('action', 'auth.password.changed')->sole()->critical)->toBeTrue();
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain('password-baru-123')->not->toContain('kata-sandi-panjang-1');
});

it('keeps the current session signed in after the change and drops a stale one', function () {
    $user = authTestUser();
    $epoch = $user->session_epoch;
    $this->actingAs($user)->withSession(['auth.epoch' => $epoch]);

    changePassword('kata-sandi-panjang-1', 'password-baru-123')->assertRedirect('/profile');

    $this->actingAs($user->fresh())->get(route('management.home'))->assertOk(); // sesi ini tetap hidup (model dimuat ulang seperti request nyata)
    $this->actingAs($user->fresh())->withSession(['auth.epoch' => $epoch])->get(route('management.home'))->assertRedirect(route('login')); // perangkat lain
});

it('lets the forced user reach only the profile page and logout until the password is changed', function () {
    $user = authTestUser(attributes: ['must_change_password' => true]);
    $this->actingAs($user);

    $this->get(route('management.home'))->assertRedirect(route('profile.edit'));
    $this->get(route('profile.edit'))->assertOk();

    changePassword('kata-sandi-panjang-1', 'password-baru-123');
    $this->actingAs($user->fresh())->get(route('management.home'))->assertOk();
});

it('lets a forced user sign out', function () {
    $user = authTestUser(attributes: ['must_change_password' => true]);

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('throttles wrong current passwords', function () {
    $user = authTestUser();
    $this->actingAs($user);

    foreach (range(1, 5) as $_) {
        changePassword('salah-salah-1', 'password-baru-123');
    }

    changePassword('kata-sandi-panjang-1', 'password-baru-123')->assertSessionHasErrors('current_password');
    expect(Hash::check('kata-sandi-panjang-1', $user->fresh()->password))->toBeTrue();
});

it('shows the profile with the account details and the password form, in both languages', function () {
    $user = authTestUser(attributes: ['name' => 'Siti Aminah', 'username' => 'sms-0042']);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Siti Aminah')->assertSee('sms-0042')->assertSee('name="current_password"', false);
    $this->actingAs($user)->withSession(['locale' => 'en'])->get(route('profile.edit'))->assertOk()->assertSee('Change password')->assertDontSee('auth::');
});

it('validates through the action as well (no way around the policy)', function () {
    $user = authTestUser();

    expect(fn () => app(ChangeOwnPassword::class)->handle($user, 'kata-sandi-panjang-1', 'pendek', null))->toThrow(ValidationException::class);
});
