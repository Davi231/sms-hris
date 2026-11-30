<?php

use App\Models\User;
use Tests\Support\Rbac;

function navLabels(string $portal, string $config): array
{
    return array_map(
        fn (array $item) => __("common.nav.{$portal}.{$item['key']}"),
        config("navigation.{$config}"),
    );
}

it('has the menu skeletons defined in PRD J plus the approved guide menu', function () {
    expect(array_column(config('navigation.management'), 'key'))->toBe([
        'dashboard', 'inbox', 'people_organization', 'clients_projects', 'time', 'work_kpi',
        'recruitment', 'compensation', 'hr_administration', 'helpdesk', 'reports', 'settings',
        'guide', // di luar PRD J: keputusan pemilik proyek 2026-11-30
    ]);

    expect(array_column(config('navigation.employee'), 'key'))->toBe([
        'home', 'attendance', 'schedule', 'work_report', 'requests', 'kpi',
        'payroll_tax', 'contracts', 'helpdesk', 'profile', 'inbox',
    ]);

    expect(array_column(config('navigation.employee_bottom'), 'key'))->toBe(['home', 'activity', 'inbox', 'profile']);

    expect(array_column(config('navigation.career'), 'key'))->toBe([
        'jobs', 'job_detail', 'apply', 'my_applications', 'profile',
    ]);
});

function userWithMenuAccess(): void
{
    // Item menu bertanda 'can' hanya tampil bagi yang berhak (kosmetik; rute tetap dijaga di server).
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('menu-viewer', ['RBAC.view']));
    test()->actingAs($user);
}

it('renders the Management layout with 13 translated menu items in both languages', function (string $locale) {
    app()->setLocale($locale);
    userWithMenuAccess();

    expect(config('navigation.management'))->toHaveCount(13);

    $this->blade('<x-layouts.management title="Page">content</x-layouts.management>')
        ->assertSeeInOrder(navLabels('management', 'management'))
        ->assertSee('Page')
        ->assertSee('content')
        ->assertSee(__('common.locale.switch'), false)
        ->assertDontSee('common.');
})->with(['id', 'en']);

it('renders the Employee layout with the 4-item bottom menu in both languages', function (string $locale) {
    app()->setLocale($locale);

    $this->blade('<x-layouts.employee title="Page">content</x-layouts.employee>')
        ->assertSeeInOrder(navLabels('employee', 'employee_bottom'))
        ->assertSee('content')
        ->assertDontSee('common.');
})->with(['id', 'en']);

it('renders the Employee quick access with the remaining menu items', function (string $locale) {
    app()->setLocale($locale);

    $view = $this->blade('<x-nav.quick-access />');

    $view->assertSeeInOrder([
        __('common.nav.employee.attendance'), __('common.nav.employee.schedule'),
        __('common.nav.employee.work_report'), __('common.nav.employee.requests'),
        __('common.nav.employee.kpi'), __('common.nav.employee.payroll_tax'),
        __('common.nav.employee.contracts'), __('common.nav.employee.helpdesk'),
    ])->assertDontSee('common.');

    // Home, Inbox, Profile ada di menu bawah, bukan di quick access.
    expect((string) $view)->not->toContain('>'.__('common.nav.employee.home').'<');
})->with(['id', 'en']);

it('renders the Career layout with 5 translated menu items in both languages', function (string $locale) {
    app()->setLocale($locale);

    $this->blade('<x-layouts.career title="Page">content</x-layouts.career>')
        ->assertSeeInOrder(navLabels('career', 'career'))
        ->assertSee('content')
        ->assertDontSee('common.');
})->with(['id', 'en']);

it('shows the language switcher only where it is enabled', function () {
    $this->blade('<x-layouts.management>x</x-layouts.management>')->assertSee('name="locale"', false);
    $this->blade('<x-layouts.employee>x</x-layouts.employee>')->assertDontSee('name="locale"', false);
    $this->blade('<x-layouts.career>x</x-layouts.career>')->assertDontSee('name="locale"', false);

    // Dapat diaktifkan tanpa kerja ulang.
    config(['hris.locale_switcher.employee' => true, 'hris.locale_switcher.career' => true]);

    $this->blade('<x-layouts.employee>x</x-layouts.employee>')->assertSee('name="locale"', false);
    $this->blade('<x-layouts.career>x</x-layouts.career>')->assertSee('name="locale"', false);
});

it('renders menu items without a module as disabled, not as links', function () {
    userWithMenuAccess();
    $html = (string) $this->blade('<x-layouts.management>x</x-layouts.management>');

    // Dashboard, Settings (RBAC), dan Inbox (NTF) selalu tertaut bila diizinkan; sembilan lainnya tanpa tautan langsung.
    expect(substr_count($html, 'aria-disabled="true"'))->toBe(9)->and($html)->toContain('href="'.route('rbac.roles').'"')
        ->and($html)->not->toContain('href="#"');
});

it('hides a gated menu item from users without the permission (cosmetic only)', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $html = (string) $this->blade('<x-layouts.management>x</x-layouts.management>');

    expect($html)->not->toContain(route('rbac.roles'))->and(substr_count($html, 'aria-disabled="true"'))->toBe(9);
});
