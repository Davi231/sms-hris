<?php

namespace Tests\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * Pemeriksa guard 2: master yang dirujuk tidak boleh hard delete.
 * Daftar master ada di tests/Guards/masters.php dan diisi saat modulnya dibangun.
 */
final class MasterGuard
{
    /** Nama model yang pasti master (PRD aturan 9). Kalau ada di modul tetapi belum didaftarkan, guard gagal. */
    private const MASTER_NAMES = ['Employee', 'Client', 'Project', 'Site', 'Position', 'Unit', 'OrgUnit'];

    /** @return list<class-string> */
    public static function registry(): array
    {
        return require __DIR__.'/../Guards/masters.php';
    }

    /** @return list<class-string> model di app/Modules/<Modul>/Models yang namanya termasuk master tetapi belum didaftarkan */
    public static function unregistered(): array
    {
        $missing = [];

        foreach (glob(app_path('Modules/*/Models/*.php')) ?: [] as $file) {
            $name = basename($file, '.php');

            if (! in_array($name, self::MASTER_NAMES, true) && ! Str::endsWith($name, 'Template')) {
                continue;
            }

            $class = 'App\\Modules\\'.basename(dirname($file, 2)).'\\Models\\'.$name;

            if (! in_array($class, self::registry(), true)) {
                $missing[] = $class;
            }
        }

        return $missing;
    }

    /**
     * @param  list<class-string>  $classes
     * @return array<class-string, string> kelas => alasan pelanggaran
     */
    public static function modelViolations(array $classes): array
    {
        $violations = [];

        foreach ($classes as $class) {
            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                $violations[$class] = 'bukan model Eloquent yang ada';

                continue;
            }

            $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($class), true);
            $statusDeactivation = defined($class.'::DEACTIVATION_COLUMN');

            if (! $softDeletes && ! $statusDeactivation) {
                $violations[$class] = 'tidak memakai SoftDeletes dan tidak punya DEACTIVATION_COLUMN';
            }
        }

        return $violations;
    }

    /**
     * @param  iterable<Route>  $routes
     * @param  list<class-string>  $classes
     * @return list<string> rute DELETE yang menyentuh resource master
     */
    public static function deleteRoutes(iterable $routes, array $classes): array
    {
        $slugs = array_map(fn (string $class) => Str::kebab(Str::plural(class_basename($class))), $classes);
        $found = [];

        foreach ($routes as $route) {
            if (! in_array('DELETE', $route->methods(), true)) {
                continue;
            }

            if (array_intersect($slugs, explode('/', $route->uri())) !== []) {
                $found[] = 'DELETE '.$route->uri();
            }
        }

        return $found;
    }
}
