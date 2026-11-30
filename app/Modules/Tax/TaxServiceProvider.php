<?php

namespace App\Modules\Tax;

use App\Support\Module\ModuleServiceProvider;

class TaxServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'tax';
    }
}
