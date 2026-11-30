<?php

namespace App\Modules\Notification\Channels;

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;

/** Kanal pengiriman di luar inbox. Gagal = melempar exception; pemanggil (job) yang mengatur retry. */
interface NotificationChannel
{
    public function name(): string;

    public function send(InboxMessage $message, User $recipient): void;
}
