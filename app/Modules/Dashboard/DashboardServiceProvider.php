<?php

namespace App\Modules\Dashboard;

use App\Support\Module\ModuleServiceProvider;

class DashboardServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'dash';
    }
}
