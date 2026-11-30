<?php

use App\Models\User;
use App\Modules\Auth\Events\ApplicantRegistered;
use App\Modules\Rbac\Models\RoleAssignment;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\Rbac;

require_once __DIR__.'/helpers.php';

/*
| Pelamar Career mendaftar sederhana: tanpa verifikasi email, dengan throttle dan honeypot.
| "Lupa password?" hanya petunjuk menghubungi admin/HR.
*/

function register(array $overrides = [])
{
    return test()->from('/register')->post(route('register.store'), array_merge([
        'name' => 'Rina Pelamar', 'email' => 'rina@example.test', 'password' => 'password-8x', 'password_confirmation' => 'password-8x', 'website' => '',
    ], $overrides));
}

it('registers an Active applicant account right away, without any email', function () {
    Notification::fake();

    register()->assertRedirect(route('login'))->assertSessionHas('status');

    $user = User::where('email', 'rina@example.test')->sole();
    expect($user->status->value)->toBe('active')->and($user->account_type->value)->toBe('applicant')
        ->and($user->must_change_password)->toBeFalse()->and(Hash::check('password-8x', $user->password))->toBeTrue();
    Notification::assertNothingSent();
});

it('lets the applicant sign in at once and gives them the Applicant role when it is live', function () {
    Rbac::role('applicant', ['PORTAL.career', 'CAR.view']);

    register();

    $this->post(route('login.store'), ['identity' => 'rina@example.test', 'password' => 'password-8x'])->assertRedirect(route('career.account'));
    $user = User::where('email', 'rina@example.test')->sole();
    expect(RoleAssignment::where('user_id', $user->id)->where('status', 'active')->count())->toBe(1);
});

it('dispatches ApplicantRegistered once', function () {
    Event::fake([ApplicantRegistered::class]);

    register();

    Event::assertDispatchedTimes(ApplicantRegistered::class, 1);
});

it('swallows honeypot submissions without creating an account', function () {
    register(['website' => 'http://spam.example'])->assertRedirect(route('login'));

    expect(User::where('email', 'rina@example.test')->exists())->toBeFalse();
});

it('applies the 8-character minimum, confirmation and unique email', function () {
    register(['password' => 'pendek7', 'password_confirmation' => 'pendek7'])->assertSessionHasErrors('password');
    register(['password_confirmation' => 'beda-beda'])->assertSessionHasErrors('password');

    register();
    register()->assertSessionHasErrors('email');
    expect(User::where('email', 'rina@example.test')->count())->toBe(1);
});

it('throttles registration attempts', function () {
    foreach (range(1, 10) as $i) {
        register(['email' => "p{$i}@example.test"]);
    }

    register(['email' => 'p11@example.test'])->assertStatus(429);
});

describe('forgot password help', function () {
    it('shows only instructions to contact the admin/HR, in both languages, without a form', function () {
        $this->get(route('password.request'))->assertOk()->assertSee(__('auth::auth.forgot.body'))->assertDontSee('name="identity"', false)->assertDontSee('type="password"', false)->assertDontSee('type="email"', false);
        $this->withSession(['locale' => 'en'])->get(route('password.request'))->assertOk()->assertSee('administrator');
    });

    it('has no endpoint that sends or accepts reset requests', function () {
        $this->post('/forgot-password', ['identity' => 'x@example.test'])->assertStatus(405);
        expect(Route::has('password.email'))->toBeFalse()->and(Route::has('password.update'))->toBeFalse()
            ->and(Route::has('activation.store'))->toBeFalse();
    });

    it('is linked from the login page', function () {
        $this->get(route('login'))->assertSee(route('password.request'), false);
    });
});
