<?php

namespace App\Modules\Benefit;

use App\Support\Module\ModuleServiceProvider;

class BenefitServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ben';
    }
}
