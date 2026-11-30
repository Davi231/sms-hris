<?php

namespace App\Modules\Document;

use App\Modules\Config\Parameters;
use App\Modules\Document\Console\ScanPendingCommand;
use App\Modules\Document\Scanning\BuiltinHeuristicScanner;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class DocumentServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'doc';
    }

    public function register(): void
    {
        $this->app->singleton(DocumentOwners::class);
        // TODO-DEC-08: pemindai sementara (heuristik). Ganti binding ini saat client memilih layanan antivirus.
        $this->app->bind(MalwareScanner::class, BuiltinHeuristicScanner::class);
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register(DocumentCategories::parameterDefinitions()));
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ScanPendingCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('documents:scan-pending')->everyTenMinutes()->withoutOverlapping());
    }
}
