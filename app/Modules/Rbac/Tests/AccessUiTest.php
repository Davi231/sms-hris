<?php

use App\Models\User;
use App\Modules\Rbac\Actions\AssignRole;
use App\Modules\Rbac\Actions\CreateRole;
use App\Modules\Rbac\Livewire\AssignmentForm;
use App\Modules\Rbac\Livewire\PermissionPreview;
use App\Modules\Rbac\Livewire\RoleEditor;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/*
| UI-RBAC-01 (/settings/access): halaman, aksi, dan state standar (kosong vs tanpa hasil,
| validasi, sukses dengan ID transaksi, penolakan dengan ID referensi).
*/

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function uiAdmin(?array $permissions = null): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('ui-admin-'.$user->id, $permissions ?? [
        'PORTAL.management', 'RBAC.view', 'RBAC.create', 'RBAC.update', 'RBAC.review', 'RBAC.assign', 'RBAC.revoke', 'RBAC.approve', 'RBAC.preview', 'AUTH.create', 'AUTH.deactivate', 'AUTH.activate', 'AUTH.reset_password',
    ]));

    return $user;
}

function uiKey(): string
{
    return (string) Str::uuid();
}

it('has a translation for every literal rbac key used in code and views, in both languages', function () {
    $keys = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules/Rbac'), FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (preg_match('/\.php$/', $file) && ! str_contains($file, '/lang/') && ! str_contains($file, '/Tests/')) {
            preg_match_all('/rbac::rbac\.([a-z_]+(?:\.[a-z_]+)*)(?![\w.\'$])/', file_get_contents($file), $m);
            array_push($keys, ...$m[1]);
        }
    }

    $missing = [];
    foreach (['id', 'en'] as $locale) {
        $lang = require app_path("Modules/Rbac/lang/{$locale}/rbac.php");
        foreach (array_unique($keys) as $key) {
            if (Arr::get($lang, $key) === null) {
                $missing[] = "{$locale}: {$key}";
            }
        }
    }

    expect($missing)->toBe([]);
});

describe('pages', function () {
    it('shows the roles list with the create form to someone who may create', function () {
        $admin = uiAdmin();
        Rbac::role('payroll_staff', ['PAY.view']);

        $this->actingAs($admin)->get(route('rbac.roles'))->assertOk()
            ->assertSee('payroll_staff')->assertSee(__('rbac::rbac.ui.create_role'))->assertSee('name="key"', false);
    });

    it('hides create from a viewer and refuses the page to anyone without RBAC.view', function () {
        $viewer = uiAdmin(['PORTAL.management', 'RBAC.view']);
        $nobody = uiAdmin(['PORTAL.management']);

        $this->actingAs($viewer)->get(route('rbac.roles'))->assertOk()->assertDontSee('name="key"', false);
        $this->actingAs($nobody)->get(route('rbac.roles'))->assertForbidden();
        $this->actingAs($nobody)->get(route('rbac.assignments'))->assertForbidden();
        $this->actingAs($nobody)->get(route('rbac.accounts'))->assertForbidden();
        $this->actingAs($nobody)->get(route('rbac.preview'))->assertForbidden();
    });

    it('shows the filter-without-results state with a reset action', function () {
        $admin = uiAdmin();

        $this->actingAs($admin)->get(route('rbac.roles', ['search' => 'zzz-tidak-ada']))->assertOk()
            ->assertSee(__('common.ui.empty_no_results_title'))->assertSee(__('common.ui.reset_filters'));
    });

    it('renders every page in English without raw keys', function () {
        $admin = uiAdmin();
        $this->actingAs($admin)->withSession(['locale' => 'en']);

        foreach (['rbac.roles', 'rbac.assignments', 'rbac.accounts', 'rbac.preview'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('rbac::')->assertDontSee('auth::')->assertSee('Access &amp; roles', false);
        }
    });
});

describe('role actions', function () {
    it('creates a draft role and lands on its editor with a transaction id', function () {
        $admin = uiAdmin();

        $response = $this->actingAs($admin)->post(route('rbac.roles.store'), ['key' => 'pay_viewer', 'name' => 'Pay Viewer', 'requires_mfa' => '1']);

        $role = Role::where('key', 'pay_viewer')->sole();
        $response->assertRedirect(route('rbac.roles.show', $role))->assertSessionHas('feedback.type', 'success');
        expect(session('feedback.id'))->toStartWith('TRX-');
    });

    it('refuses creation without RBAC.create (403) and validates the key inline', function () {
        $viewer = uiAdmin(['PORTAL.management', 'RBAC.view']);
        $this->actingAs($viewer)->post(route('rbac.roles.store'), ['key' => 'x_role', 'name' => 'X'])->assertForbidden();

        $admin = uiAdmin();
        $this->actingAs($admin)->from(route('rbac.roles'))->post(route('rbac.roles.store'), ['key' => 'Bad Key', 'name' => 'X'])->assertSessionHasErrors('key');
    });

    it('edits permissions in the Livewire editor and saves a draft only', function () {
        $admin = uiAdmin();
        $role = app(CreateRole::class)->handle($admin, 'pay_viewer', 'Pay Viewer', null, true, null, [], []);

        Livewire::actingAs($admin)->test(RoleEditor::class, ['role' => $role])
            ->set('selected.PAY__view', true)->set('fieldLevels.employee__salary', 'view')->call('save')
            ->assertSet('feedback.type', 'success');

        $version = $role->versions()->sole()->fresh();
        expect($version->status)->toBe('draft')->and($version->permissionKeys())->toBe(['PAY.view'])
            ->and($version->fields->pluck('level', 'field_key')->all())->toBe(['employee.salary' => 'view']);
        expect($role->fresh()->current_version_id)->toBeNull();
    });

    it('shows a reference id instead of details when the editor save is not allowed', function () {
        $admin = uiAdmin();
        $role = app(CreateRole::class)->handle($admin, 'pay_viewer', 'Pay Viewer', null, true, null, [], []);
        $viewer = uiAdmin(['PORTAL.management', 'RBAC.view']);

        $component = Livewire::actingAs($viewer)->test(RoleEditor::class, ['role' => $role])->set('selected.PAY__view', true)->call('save');

        expect($component->get('feedback.type'))->toBe('error')->and($component->get('feedback.id'))->toStartWith('REF-');
        expect($role->versions()->sole()->permissionKeys())->toBe([]);
    });

    it('does not mount the editor for someone without RBAC.view', function () {
        $admin = uiAdmin();
        $role = app(CreateRole::class)->handle($admin, 'pay_viewer', 'Pay Viewer', null, true, null, [], []);

        Livewire::actingAs(uiAdmin(['PORTAL.management']))->test(RoleEditor::class, ['role' => $role])->assertForbidden();
    });

    it('runs the review and activation buttons through POST with a different reviewer', function () {
        $maker = uiAdmin();
        $reviewer = uiAdmin();
        $role = app(CreateRole::class)->handle($maker, 'pay_viewer', 'Pay Viewer', null, true, null, ['PAY.view'], []);
        $version = $role->versions()->sole();

        $this->actingAs($maker)->post(route('rbac.versions.review', [$role, $version]), ['key' => uiKey()])->assertSessionHas('feedback.type', 'error'); // reviu sendiri ditolak
        expect($version->fresh()->status)->toBe('draft');

        $this->actingAs($reviewer)->post(route('rbac.versions.review', [$role, $version]), ['key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($maker)->post(route('rbac.versions.activate', [$role, $version]), ['key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($role->fresh()->current_version_id)->toBe($version->id);
    });

    it('revokes a role with a reason through the confirmation form', function () {
        $admin = uiAdmin();
        $role = Rbac::role('old', ['PAY.view']);

        $this->actingAs($admin)->post(route('rbac.roles.revoke', $role), ['reason' => 'tidak dipakai', 'key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($role->fresh()->revoked_at)->not->toBeNull();

        $this->actingAs($admin)->post(route('rbac.roles.revoke', Rbac::role('old2', ['PAY.view'])), ['reason' => 'x', 'key' => uiKey()])->assertSessionHasErrors('reason');
    });
});

describe('assignments', function () {
    it('assigns a routine role from the Livewire form with a transaction id', function () {
        $admin = uiAdmin();
        $target = User::factory()->create(['email' => 'target@example.test']);
        $role = Rbac::role('viewer', ['PAY.view']);

        $component = Livewire::actingAs($admin)->test(AssignmentForm::class)
            ->set('email', 'target@example.test')->set('roleId', $role->id)->set('reason', 'tugas baru')
            ->set('scopes', [['type' => 'site', 'resource_type' => '', 'ref' => '9']])->call('assign');

        expect($component->get('feedback.type'))->toBe('success')->and($component->get('feedback.id'))->toStartWith('TRX-');
        expect(RoleAssignment::where('user_id', $target->id)->sole()->status)->toBe('active');
    });

    it('says a critical grant is pending, and shows a reference id on a self-assignment', function () {
        $admin = uiAdmin();
        User::factory()->create(['email' => 'target@example.test']);
        $role = Rbac::role('payroll_manager', ['PAY.approve']);
        Permission::where('key', 'PAY.approve')->update(['is_critical' => true]);

        $component = Livewire::actingAs($admin)->test(AssignmentForm::class)
            ->set('email', 'target@example.test')->set('roleId', $role->id)->set('reason', 'tugas baru')->call('assign');
        expect($component->get('feedback.message'))->toBe(__('rbac::rbac.ui.assignment_pending'));

        $self = Livewire::actingAs($admin)->test(AssignmentForm::class)
            ->set('email', $admin->email)->set('roleId', $role->id)->set('reason', 'saya sendiri')->call('assign');
        expect($self->get('feedback.type'))->toBe('error')->and($self->get('feedback.id'))->toStartWith('REF-');
    });

    it('validates inline: required fields, unknown user, bad scope', function () {
        $admin = uiAdmin();
        $role = Rbac::role('viewer', ['PAY.view']);

        Livewire::actingAs($admin)->test(AssignmentForm::class)->call('assign')->assertHasErrors(['email', 'roleId', 'reason']);
        Livewire::actingAs($admin)->test(AssignmentForm::class)->set('email', 'hantu@example.test')->set('roleId', $role->id)->set('reason', 'tugas baru')->call('assign')->assertHasErrors('email');

        User::factory()->create(['email' => 'target@example.test']);
        Livewire::actingAs($admin)->test(AssignmentForm::class)->set('email', 'target@example.test')->set('roleId', $role->id)->set('reason', 'tugas baru')
            ->set('scopes', [['type' => 'site', 'resource_type' => '', 'ref' => '']])->call('assign')->assertHasErrors('scopes');
    });

    it('approves, rejects and revokes through POST, with the right people only', function () {
        $maker = uiAdmin();
        $checker = uiAdmin();
        $role = Rbac::role('payroll_manager', ['PAY.approve']);
        Permission::where('key', 'PAY.approve')->update(['is_critical' => true]);
        $one = app(AssignRole::class)->handle($maker, User::factory()->create(), $role, [['type' => 'company']], BusinessDate::today(), null, 'a', uiKey());
        $two = app(AssignRole::class)->handle($maker, User::factory()->create(), $role, [['type' => 'company']], BusinessDate::today(), null, 'b', uiKey());

        $this->actingAs($maker)->post(route('rbac.assignments.approve', $one), ['key' => uiKey()])->assertSessionHas('feedback.type', 'error');
        expect($one->fresh()->status)->toBe('pending_approval');

        $this->actingAs($checker)->post(route('rbac.assignments.approve', $one), ['key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($checker)->post(route('rbac.assignments.reject', $two), ['reason' => 'tidak sesuai', 'key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($one->fresh()->status)->toBe('active')->and($two->fresh()->status)->toBe('rejected');

        $this->actingAs($maker)->post(route('rbac.assignments.revoke', $one), ['reason' => 'selesai tugas', 'key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($one->fresh()->status)->toBe('revoked');
    });

    it('lists assignments and pending approvals', function () {
        $admin = uiAdmin();
        $role = Rbac::role('viewer', ['PAY.view']);
        $user = User::factory()->create(['name' => 'Siti Contoh']);
        Rbac::grant($user, $role, [['site', 9]]);

        $this->actingAs($admin)->get(route('rbac.assignments'))->assertOk()->assertSee('Siti Contoh')->assertSee('Site #9')
            ->assertSee(__('rbac::rbac.ui.assign_role'));
    });
});

describe('accounts', function () {
    it('creates an account and shows the temporary password once, without any email', function () {
        Notification::fake();
        $admin = uiAdmin();
        $key = uiKey();

        $response = $this->actingAs($admin)->post(route('rbac.accounts.store'), ['name' => 'Siti', 'email' => 'siti@example.test', 'username' => 'sms-1', 'key' => $key])->assertOk();

        $user = User::where('email', 'siti@example.test')->sole();
        expect($user->status->value)->toBe('active')->and($user->must_change_password)->toBeTrue();
        $response->assertSee(__('rbac::rbac.ui.temp_password_once'));
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        Notification::assertNothingSent();

        // Kirim ulang dengan kunci yang sama: tidak ada akun kedua dan password tidak ditampilkan lagi.
        $again = $this->actingAs($admin)->post(route('rbac.accounts.store'), ['name' => 'Siti', 'email' => 'siti@example.test', 'key' => $key]);
        expect(User::where('email', 'siti@example.test')->count())->toBe(1);
        $again->assertDontSee(__('rbac::rbac.ui.temp_password_once'));
    });

    it('resets a password, shows it once, and forces the change', function () {
        $admin = uiAdmin();
        $target = User::factory()->create();
        $epoch = $target->fresh()->session_epoch;

        $this->actingAs($admin)->post(route('rbac.accounts.reset', $target), ['key' => uiKey()])->assertOk()->assertSee(__('rbac::rbac.ui.temp_password_once'));

        expect($target->fresh()->must_change_password)->toBeTrue()->and($target->fresh()->session_epoch)->toBe($epoch + 1);
    });

    it('deactivates and reactivates with a reason, and never the own account', function () {
        $admin = uiAdmin();
        $target = User::factory()->create();
        $epoch = $target->fresh()->session_epoch;

        $this->actingAs($admin)->post(route('rbac.accounts.deactivate', $target), ['reason' => 'cuti panjang', 'key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($target->fresh()->status->value)->toBe('inactive')->and($target->fresh()->session_epoch)->toBe($epoch + 1);

        $this->actingAs($admin)->post(route('rbac.accounts.activate', $target), ['reason' => 'kembali bertugas', 'key' => uiKey()])->assertSessionHas('feedback.type', 'success');
        expect($target->fresh()->status->value)->toBe('active');

        $this->actingAs($admin)->from(route('rbac.accounts'))->post(route('rbac.accounts.deactivate', $admin), ['reason' => 'uji coba', 'key' => uiKey()])->assertSessionHasErrors('user');
        expect($admin->fresh()->status->value)->toBe('active');
    });

    it('needs the matching AUTH permission for each action', function () {
        $viewer = uiAdmin(['PORTAL.management', 'RBAC.view']);
        $target = User::factory()->create();

        $this->actingAs($viewer)->post(route('rbac.accounts.store'), ['name' => 'X', 'email' => 'x@example.test', 'key' => uiKey()])->assertForbidden();
        $this->actingAs($viewer)->post(route('rbac.accounts.reset', $target), ['key' => uiKey()])->assertForbidden();
        $this->actingAs($viewer)->post(route('rbac.accounts.deactivate', $target), ['reason' => 'tanpa izin', 'key' => uiKey()])->assertForbidden();
        $this->actingAs($viewer)->post(route('rbac.accounts.activate', $target), ['reason' => 'tanpa izin', 'key' => uiKey()])->assertForbidden();
        expect($target->fresh()->status->value)->toBe('active');
    });

    it('lists accounts with their status', function () {
        $admin = uiAdmin();
        User::factory()->create(['name' => 'Budi Aktif']);
        User::factory()->status('inactive')->create(['name' => 'Rina Nonaktif']);

        $this->actingAs($admin)->get(route('rbac.accounts'))->assertOk()->assertSee('Budi Aktif')->assertSee('Rina Nonaktif')->assertSee('Nonaktif');
    });
});

describe('preview', function () {
    it('shows the effective permissions per assignment and simulates access', function () {
        $admin = uiAdmin();
        $target = User::factory()->create(['email' => 'target@example.test']);
        Rbac::grant($target, Rbac::role('approver', ['PAY.approve'], ['employee.salary' => 'view']), [['site', 1]]);

        $component = Livewire::actingAs($admin)->test(PermissionPreview::class)->set('email', 'target@example.test')->call('preview');

        $component->assertSee('approver')->assertSee('PAY.approve')->assertSee('Site #1')->assertSee('employee.salary');

        $yes = Livewire::actingAs($admin)->test(PermissionPreview::class)->set('email', 'target@example.test')->set('permission', 'PAY.approve')->set('site', '1')->call('simulate');
        $no = Livewire::actingAs($admin)->test(PermissionPreview::class)->set('email', 'target@example.test')->set('permission', 'PAY.approve')->set('site', '2')->call('simulate');

        expect($yes->get('answer.allowed'))->toBeTrue()->and($no->get('answer.allowed'))->toBeFalse()->and($no->get('answer.reason'))->toBe('out_of_scope');
    });

    it('reports an unknown user inline and refuses someone without RBAC.preview', function () {
        Livewire::actingAs(uiAdmin())->test(PermissionPreview::class)->set('email', 'hantu@example.test')->call('preview')->assertHasErrors('email');
        Livewire::actingAs(uiAdmin(['PORTAL.management', 'RBAC.view']))->test(PermissionPreview::class)->assertForbidden();
    });
});

describe('negative access (template)', function () {
    it('refuses direct URLs, wrong scope and wrong role', function () {
        $nobody = uiAdmin(['PORTAL.management']);
        $role = Rbac::role('viewer', ['PAY.view']);
        $assignment = Rbac::grant(User::factory()->create(), $role, [['site', 2]]);
        $siteOne = uiAdmin(['PORTAL.management', 'RBAC.view', 'RBAC.revoke']);

        foreach ([
            NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings/access/roles', fn () => $nobody, 403),
            NegativeAccess::case(NegativeAccess::URL, 'POST', "/settings/access/assignments/{$assignment->id}/revoke", fn () => $nobody, 403, ['reason' => 'tanpa izin', 'key' => uiKey()],
                fn () => expect($assignment->fresh()->status)->toBe('active')),
            NegativeAccess::case(NegativeAccess::URL, 'GET', '/settings/access/assignments', null, 302),
            NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/settings/access/roles/999999', fn () => uiAdmin(), 404),
        ] as $case) {
            NegativeAccess::run($this, $case);
        }
    });
});
