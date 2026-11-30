<?php

namespace App\Modules\Config;

use App\Support\Module\ModuleServiceProvider;

class ConfigServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'cfg';
    }

    public function register(): void
    {
        $this->app->singleton(Parameters::class);
    }
}
