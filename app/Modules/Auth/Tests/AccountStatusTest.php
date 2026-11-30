<?php

use App\Models\User;
use App\Modules\Auth\Actions\ActivateUser;
use App\Modules\Auth\Actions\DeactivateUser;
use App\Modules\Auth\Enums\UserStatus;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Rbac;

require_once __DIR__.'/helpers.php';

/*
| Status akun hanya Active/Inactive. Penonaktifan: sesi dihapus, remember token diganti, izin dan scope diikuti,
| diaudit, tidak boleh menonaktifkan diri sendiri. UX-09: akun nonaktif langsung keluar pada request berikutnya.
*/

function statusAdmin(array $scopes = [['company']], array $permissions = ['AUTH.deactivate', 'AUTH.activate']): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('status-admin-'.$user->id, $permissions), $scopes);

    return $user;
}

it('exposes exactly two statuses with translated labels', function () {
    expect(array_map(fn ($c) => $c->value, UserStatus::cases()))->toBe(['active', 'inactive']);
    expect(UserStatus::Active->label())->toBe('Aktif');
    app()->setLocale('en');
    expect(UserStatus::Inactive->label())->toBe('Inactive');
});

it('deactivates: status, sessions, remember token, epoch and audit', function () {
    config(['session.driver' => 'database']);
    $actor = statusAdmin();
    $user = authTestUser();
    DB::table('sessions')->insert([
        ['id' => 'sess-a', 'user_id' => $user->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'a', 'payload' => 'x', 'last_activity' => time()],
        ['id' => 'sess-b', 'user_id' => $user->id, 'ip_address' => '2.2.2.2', 'user_agent' => 'b', 'payload' => 'x', 'last_activity' => time()],
        ['id' => 'sess-other', 'user_id' => $actor->id, 'ip_address' => '3.3.3.3', 'user_agent' => 'c', 'payload' => 'x', 'last_activity' => time()],
    ]);
    $remember = $user->remember_token;
    $epoch = $user->session_epoch;

    app(DeactivateUser::class)->handle($actor, $user, 'keluar perusahaan', 'k1');

    $fresh = $user->fresh();
    expect($fresh->status->value)->toBe('inactive')->and($fresh->remember_token)->not->toBe($remember)->and($fresh->session_epoch)->toBe($epoch + 1)
        ->and($fresh->status_reason)->toBe('keluar perusahaan');
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)->and(DB::table('sessions')->where('user_id', $actor->id)->count())->toBe(1);
    $log = AuditLog::where('action', 'auth.account.deactivated')->sole();
    expect($log->critical)->toBeTrue()->and($log->actor_id)->toBe($actor->id)->and($log->metadata)->toMatchArray(['reason' => 'keluar perusahaan']);
});

it('rejects login right after deactivation with the generic message (UX-09)', function () {
    $actor = statusAdmin();
    $user = authTestUser();
    app(DeactivateUser::class)->handle($actor, $user, 'uji', 'k1');

    $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertSessionHasErrors(['identity' => __('auth::auth.failed')]);
    $this->assertGuest();
});

it('signs the person out on the very next request (EnsureAccountActive)', function () {
    $actor = statusAdmin();
    $user = authTestUser();
    $this->actingAs($user)->get(route('management.home'))->assertOk();

    app(DeactivateUser::class)->handle($actor, $user, 'uji', 'k1');

    $this->actingAs($user->fresh())->get(route('management.home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('reactivates and lets the user sign in again', function () {
    $actor = statusAdmin();
    $user = authTestUser();
    app(DeactivateUser::class)->handle($actor, $user, 'cuti panjang', 'k1');

    app(ActivateUser::class)->handle($actor, $user->fresh(), 'kembali bertugas', 'k2');

    expect($user->fresh()->status->value)->toBe('active');
    $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('management.home'));
    expect(AuditLog::where('action', 'auth.account.activated')->sole()->critical)->toBeTrue();
});

it('is default-deny without AUTH.deactivate / AUTH.activate', function () {
    $nobody = User::factory()->create();
    $onlyActivate = statusAdmin(permissions: ['AUTH.activate']);
    $user = authTestUser();

    expect(fn () => app(DeactivateUser::class)->handle($nobody, $user, 'x', 'k1'))->toThrow(AuthorizationException::class);
    expect(fn () => app(DeactivateUser::class)->handle($onlyActivate, $user, 'x', 'k2'))->toThrow(AuthorizationException::class);
    expect($user->fresh()->status->value)->toBe('active');
});

it('follows the grant scope: an out-of-scope user cannot be deactivated', function () {
    // Atribut unit/site/proyek akun baru tersedia setelah EMP/ASN; sampai itu hanya scope company/own/bawahan yang cocok.
    $siteScoped = statusAdmin([['site', 1]]);
    $user = authTestUser();

    expect(fn () => app(DeactivateUser::class)->handle($siteScoped, $user, 'x', 'k1'))->toThrow(AuthorizationException::class);
    expect($user->fresh()->status->value)->toBe('active');
    expect(AuditLog::where('action', 'access.denied')->where('metadata->reason', 'out_of_scope')->exists())->toBeTrue();
});

it('refuses to deactivate yourself', function () {
    $actor = statusAdmin();

    expect(fn () => app(DeactivateUser::class)->handle($actor, $actor, 'x', 'k1'))->toThrow(ValidationException::class);
    expect($actor->fresh()->status->value)->toBe('active');
});

it('is a conflict, not a second effect, when the state already matches; and idempotent per key', function () {
    $actor = statusAdmin();
    $user = authTestUser();
    app(DeactivateUser::class)->handle($actor, $user, 'x', 'same');

    expect(app(DeactivateUser::class)->handle($actor, $user->fresh(), 'x', 'same'))->toBeNull();
    expect(fn () => app(DeactivateUser::class)->handle($actor, $user->fresh(), 'x', 'other'))->toThrow(ValidationException::class);
    expect(fn () => app(ActivateUser::class)->handle($actor, authTestUser(), 'x', 'k9'))->toThrow(ValidationException::class);
    expect(AuditLog::where('action', 'auth.account.deactivated')->count())->toBe(1);
});
