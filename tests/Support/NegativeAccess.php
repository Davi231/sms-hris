<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Template akses negatif (guard 5). Setiap modul mengisi
 * app/Modules/<Modul>/Tests/NegativeAccessTest.php dengan kasus untuk tiga dimensi:
 *   ROLE  : role/permission salah  -> 403
 *   SCOPE : objek di luar scope    -> 404
 *   URL   : URL/API/unduh/ekspor langsung tanpa izin -> 403 (atau redirect login untuk tamu)
 *
 * Contoh isi modul:
 *
 *   it('menolak akses negatif', function (array $case) {
 *       NegativeAccess::run($this, $case);
 *   })->with([
 *       'role salah'  => [NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/...', fn () => $user, 403)],
 *       'scope lain'  => [NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/...', fn () => $user, 404)],
 *       'unduh langsung' => [NegativeAccess::case(NegativeAccess::URL, 'GET', '/.../download', fn () => $user, 403)],
 *   ]);
 */
final class NegativeAccess
{
    public const ROLE = 'role';

    public const SCOPE = 'scope';

    public const URL = 'url';

    public const DIMENSIONS = [self::ROLE, self::SCOPE, self::URL];

    /**
     * @param  Closure|null  $actor  mengembalikan user yang bertindak; null = tamu
     * @param  Closure|null  $unchanged  dipanggil setelah request untuk memastikan tidak ada mutasi
     * @return array<string, mixed>
     */
    public static function case(string $dimension, string $method, string $url, ?Closure $actor, int $status, array $payload = [], ?Closure $unchanged = null): array
    {
        return compact('dimension', 'method', 'url', 'actor', 'status', 'payload', 'unchanged');
    }

    /** @param  array<string, mixed>  $case */
    public static function run(TestCase $test, array $case): void
    {
        Auth::guard()->forgetUser();

        if ($case['actor'] !== null) {
            $test->actingAs(($case['actor'])());
        }

        $test->call($case['method'], $case['url'], $case['payload'])->assertStatus($case['status']);

        if ($case['unchanged'] !== null) {
            ($case['unchanged'])();
        }
    }

    /** @return list<string> dimensi yang belum muncul di sumber file test modul */
    public static function missingDimensions(string $source): array
    {
        $missing = [];

        foreach (self::DIMENSIONS as $dimension) {
            if (! str_contains($source, 'NegativeAccess::'.strtoupper($dimension))) {
                $missing[] = $dimension;
            }
        }

        return $missing;
    }
}
