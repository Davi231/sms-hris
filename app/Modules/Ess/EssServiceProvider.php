<?php

namespace App\Modules\Ess;

use App\Support\Module\ModuleServiceProvider;

class EssServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ess';
    }
}
