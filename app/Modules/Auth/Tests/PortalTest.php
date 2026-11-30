<?php

use Tests\Support\Rbac;

require_once __DIR__.'/helpers.php';

/*
| Portal tujuan setelah login (PRD J): Management, Employee, atau Career menurut hak yang berlaku.
| Halaman tujuan hanya kerangka dan dilindungi `can:PORTAL.*`.
*/

it('sends each kind of user to their own portal', function (string $permission, string $route) {
    $user = authTestUser(permissions: [$permission]);

    $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route($route));
    $this->get(route($route))->assertOk();
})->with([
    'management' => ['PORTAL.management', 'management.home'],
    'employee' => ['PORTAL.employee', 'employee.home'],
    'career' => ['PORTAL.career', 'career.account'],
]);

it('prefers management over employee when both are held', function () {
    $user = authTestUser(permissions: ['PORTAL.management']);
    Rbac::grant($user, Rbac::role('emp-'.$user->id, ['PORTAL.employee']), [['own']]);

    $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('management.home'));
});

it('shows a neutral page when the account has no effective access yet', function () {
    $user = authTestUser(permissions: []);

    $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'kata-sandi-panjang-1'])->assertRedirect(route('login.no-access'));
    $this->get(route('login.no-access'))->assertOk()->assertSee(__('auth::auth.no_access_title'));
});

it('renders the portal pages with their layouts, translated and without raw keys', function (string $permission, string $route, string $needle) {
    $user = authTestUser(permissions: [$permission]);

    $this->actingAs($user)->get(route($route))->assertOk()->assertSee($needle, false)->assertDontSee('auth::')->assertDontSee('common.');
})->with([
    ['PORTAL.management', 'management.home', 'id="sidebar"'],
    ['PORTAL.employee', 'employee.home', 'aria-label="Navigasi utama"'],
    ['PORTAL.career', 'career.account', 'id="career-menu"'],
]);
