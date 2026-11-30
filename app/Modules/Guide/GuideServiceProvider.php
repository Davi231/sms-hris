<?php

namespace App\Modules\Guide;

use App\Support\Module\ModuleServiceProvider;

class GuideServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'guide';
    }
}
