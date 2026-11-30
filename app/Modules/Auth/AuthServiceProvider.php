<?php

namespace App\Modules\Auth;

use App\Support\Module\ModuleServiceProvider;

class AuthServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'auth';
    }
}
