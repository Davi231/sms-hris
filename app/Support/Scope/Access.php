<?php

namespace App\Support\Scope;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Pertanyaan akses untuk TAMPILAN (menu, tombol): memakai evaluator yang sama tetapi tanpa menulis audit,
 * supaya menyembunyikan tombol tidak membanjiri security log. Ini kosmetik: otorisasi sebenarnya tetap di
 * rute (`can:`), Policy, dan Action (menu tersembunyi bukan otorisasi).
 */
final class Access
{
    public static function allows(string $permission, ?object $object = null): bool
    {
        $user = Auth::user();

        return $user !== null && app(AccessEvaluator::class)->simulate($user, $permission, $object)->allowed;
    }

    /**
     * Item navigasi yang boleh tampil: tanpa kunci 'can' = selalu tampil; dengan 'can' = hanya bila diizinkan.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function menu(array $items): array
    {
        $out = [];

        foreach ($items as $item) {
            // 'routes' = [[nama rute, [permission...]], ...]: tautan menuju tab pertama yang boleh dibuka pengguna (kosmetik; rute tetap dijaga).
            if (! empty($item['routes'])) {
                $target = collect($item['routes'])->first(fn ($r) => Route::has($r[0]) && collect($r[1])->contains(fn ($p) => self::allows($p)));

                if ($target !== null) {
                    $item['route'] = $target[0];
                    $out[] = $item;
                } elseif (empty($item['route'])) {
                    $out[] = $item; // modul belum bisa dibuka pengguna ini: tetap tampil nonaktif (coming soon)
                }

                continue;
            }

            if (empty($item['can']) || collect((array) $item['can'])->contains(fn ($p) => self::allows($p))) {
                $out[] = $item;
            }
        }

        return $out;
    }
}
