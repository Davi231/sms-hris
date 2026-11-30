<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/*
| GUARD 5 — Template akses negatif (dataset role, scope, URL) diisi per modul.
| Guard ini memeriksa (a) setiap modul di app/Modules punya
| Tests/NegativeAccessTest.php yang memakai NegativeAccess dan menutup tiga
| dimensi ROLE, SCOPE, URL; (b) template itu sendiri bekerja pada rute uji.
|
| PERLU DIPERLUAS: tiap modul baru wajib mengisi file itu (default deny). Saat ini
| belum ada modul, jadi pemeriksaan (a) kosong.
*/

it('requires every module to fill the negative access template', function () {
    $problems = [];

    foreach (glob(app_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $module) {
        $file = "{$module}/Tests/NegativeAccessTest.php";

        if (! is_file($file)) {
            $problems[] = basename($module).': Tests/NegativeAccessTest.php tidak ada';

            continue;
        }

        foreach (NegativeAccess::missingDimensions(file_get_contents($file)) as $dimension) {
            $problems[] = basename($module).": dimensi '{$dimension}' belum ada";
        }
    }

    expect($problems)->toBe([]);
});

it('detects missing dimensions in a module file (the guard itself works)', function () {
    $source = "NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/x', null, 403); NegativeAccess::URL";

    expect(NegativeAccess::missingDimensions($source))->toBe(['scope']);
});

describe('template on sample routes', function () {
    beforeEach(function () {
        // Hak diberikan lewat RBAC sungguhan (AccessEvaluator via Gate), bukan Gate::define.
        Route::middleware(['web', 'auth', 'can:GUARD.view'])->get('/_guard/sites/{site}', fn (string $site) => $site === 'site-a' ? 'ok' : abort(404));
        Route::middleware(['web', 'auth', 'can:GUARD.download'])->get('/_guard/sites/{site}/download', fn () => 'file');
    });

    function guardUser(string $email, array $permissions): User
    {
        $user = User::factory()->create(['email' => $email]);
        Rbac::grant($user, Rbac::role('guard-'.$email, $permissions));

        return $user;
    }

    it('lets the right actor through (control, so the template is not vacuous)', function () {
        $this->actingAs(guardUser('viewer@example.test', ['GUARD.view']))
            ->get('/_guard/sites/site-a')->assertOk();
    });

    it('rejects negative cases on all three dimensions', function () {
        $viewerUser = guardUser('viewer@example.test', ['GUARD.view']);
        $otherUser = guardUser('other@example.test', []);
        $viewer = fn () => $viewerUser;
        $other = fn () => $otherUser;

        $cases = [
            NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/_guard/sites/site-a', $other, 403),
            NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/_guard/sites/site-b', $viewer, 404),
            NegativeAccess::case(NegativeAccess::URL, 'GET', '/_guard/sites/site-a/download', $viewer, 403),
            NegativeAccess::case(NegativeAccess::URL, 'GET', '/_guard/sites/site-a', null, 302),
        ];

        foreach ($cases as $case) {
            NegativeAccess::run($this, $case);
        }
    });
});
