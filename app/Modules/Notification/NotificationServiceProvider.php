<?php

namespace App\Modules\Notification;

use App\Modules\Notification\Channels\ChannelRegistry;
use App\Modules\Notification\Console\SendRemindersCommand;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class NotificationServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ntf';
    }

    public function register(): void
    {
        $this->app->singleton(ChannelRegistry::class);
        $this->app->singleton(Notifier::class);
        $this->app->scoped(Inbox::class);
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendRemindersCommand::class]);
        }

        // Pengingat dijalankan terjadwal; sumbernya didaftarkan modul pemilik dengan tag `ntf.reminder_sources`.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('notifications:send-reminders')->everyFifteenMinutes()->withoutOverlapping());
    }
}
