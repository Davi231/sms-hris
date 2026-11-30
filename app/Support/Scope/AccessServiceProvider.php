<?php

namespace App\Support\Scope;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Memasang AccessEvaluator ke Gate. Semua ability berbentuk MODUL.aksi (mis. PAY.approve)
 * diputuskan di sini, sehingga middleware `can:`, ->can(), dan Gate::allows() memakai satu logika.
 * Ability Laravel biasa (view, update, ...) tidak disentuh dan tetap lewat policy.
 */
class AccessServiceProvider extends ServiceProvider
{
    public const ABILITY_PATTERN = '/^[A-Z][A-Z0-9]*\.[a-z][a-z0-9_]*$/';

    public function register(): void
    {
        $this->app->singleton(SubordinateResolver::class, NullSubordinateResolver::class);
        $this->app->singleton(MfaContext::class, SessionMfaContext::class);
        $this->app->singleton(AccessEvaluator::class);
        $this->app->singleton(FieldFilter::class);
    }

    public function boot(): void
    {
        // @access('RBAC.create') ... @endaccess : tampilan saja, tanpa audit (lihat Access).
        Blade::if('access', fn (string $permission, ?object $object = null) => Access::allows($permission, $object));

        Gate::before(function (?User $user, string $ability, array $arguments) {
            if (preg_match(self::ABILITY_PATTERN, $ability) !== 1) {
                return null;
            }

            $object = is_object($arguments[0] ?? null) ? $arguments[0] : null;

            return $this->app->make(AccessEvaluator::class)->decide($user, $ability, $object)->toResponse();
        });
    }
}
