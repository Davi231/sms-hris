<?php

namespace App\Modules\Asset;

use App\Support\Module\ModuleServiceProvider;

class AssetServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ast';
    }
}
