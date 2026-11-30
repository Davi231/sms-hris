<?php

namespace App\Modules\Notification\Console;

use App\Modules\Notification\ReminderRunner;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'notifications:send-reminders';

    protected $description = 'Mengirim pengingat sesuai aturan (tanpa pengiriman ganda).';

    public function handle(ReminderRunner $runner): int
    {
        $sent = $runner->run($this->laravel->tagged('ntf.reminder_sources'));

        $this->info("Pengingat terkirim: {$sent}");

        return self::SUCCESS;
    }
}
