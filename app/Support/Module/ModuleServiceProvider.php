<?php

namespace App\Support\Module;

use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Dasar service provider modul (CLAUDE.md: app/Modules/<Modul>/...).
 * Mendaftarkan terjemahan ber-namespace, migrasi, view, dan rute modul bila foldernya ada.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Namespace terjemahan/view, mis. 'auth' => __('auth::auth.login_title'). */
    abstract protected function namespace(): string;

    protected function modulePath(string $suffix = ''): string
    {
        return dirname((new ReflectionClass($this))->getFileName()).($suffix === '' ? '' : '/'.$suffix);
    }

    public function boot(): void
    {
        if (is_dir($this->modulePath('lang'))) {
            $this->loadTranslationsFrom($this->modulePath('lang'), $this->namespace());
        }

        if (is_dir($this->modulePath('Database/migrations'))) {
            $this->loadMigrationsFrom($this->modulePath('Database/migrations'));
        }

        if (is_dir($this->modulePath('resources/views'))) {
            $this->loadViewsFrom($this->modulePath('resources/views'), $this->namespace());
        }

        if (is_file($this->modulePath('routes.php'))) {
            $this->loadRoutesFrom($this->modulePath('routes.php'));
        }

        $this->bootModule();
    }

    /** Kait untuk modul: policy, Livewire, listener. */
    protected function bootModule(): void {}
}
