<?php

namespace App\Modules\Audit;

use App\Support\Audit\CorrelationId;
use App\Support\Module\ModuleServiceProvider;

class AuditServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'audit';
    }

    public function register(): void
    {
        $this->app->singleton(CorrelationId::class);
    }
}
