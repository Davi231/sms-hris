<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Time\BusinessDate;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/*
| Akses negatif CFG (template NegativeAccess):
|  ROLE : tanpa permission CFG ditolak; pembuat draf tidak bisa menyetujui; penyetuju tidak bisa mengubah; pembaca tidak bisa menulis;
|  SCOPE: kunci parameter yang tidak dikenal = 404 (konfigurasi global, tidak ada scope per objek);
|  URL  : URL/POST/impor langsung tanpa sesi diarahkan ke login; tidak ada perubahan data.
*/

beforeEach(fn () => app(PermissionCatalog::class)->sync());

function negUser(array $permissions): User
{
    $user = User::factory()->create();
    Rbac::grant($user, Rbac::role('neg-'.$user->id, $permissions));

    return $user;
}

it('refuses on role, scope and direct URL', function () {
    $key = 'auth.login.max_attempts';
    $row = SystemParameter::create(['key' => $key, 'value' => 7, 'effective_from' => BusinessDate::now()->addDay()->toDateString(), 'version' => 1, 'status' => 'validated', 'created_by' => 1, 'last_edited_by' => 1]);
    $nobody = negUser([]);
    $viewer = negUser(['CFG.view']);
    $configure = negUser(['CFG.configure']);
    $publish = negUser(['CFG.publish']);
    $unchanged = fn () => expect($row->fresh()->status)->toBe('validated')->and(SystemParameter::count())->toBe(1);
    $draft = ['value' => '9', 'effective_from' => BusinessDate::now()->addDays(2)->toDateString(), 'key' => 'n1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/settings/parameters/{$key}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings/import', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/parameters/{$key}/draft", fn () => $viewer, 403, $draft, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/parameters/{$key}/draft", fn () => $publish, 403, $draft, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/parameters/{$key}/versions/1/publish", fn () => $configure, 403, ['key' => 'n2'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/parameters/{$key}/versions/1/return", fn () => $configure, 403, ['key' => 'n3', 'reason' => 'x'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/parameters/{$key}/rollback", fn () => $publish, 403, ['key' => 'n4', 'source_version' => 1], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/settings/import', fn () => $publish, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/settings/import/apply', fn () => $viewer, 403, ['token' => 'x', 'key' => 'n5']),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/settings/parameters/tidak.ada', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', '/settings/parameters/tidak.ada/draft', fn () => $configure, 404, $draft, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/settings/parameters/{$key}/versions/99/publish", fn () => $publish, 404, ['key' => 'n6'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/settings', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/settings/parameters/{$key}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/settings/parameters/{$key}/versions/1/publish", null, 302, ['key' => 'n7'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/settings/parameters/{$key}/draft", null, 302, $draft, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/settings/import', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});
