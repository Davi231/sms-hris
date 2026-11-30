<?php

namespace App\Modules\Notification\Channels;

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;
use Illuminate\Support\Facades\Mail;

/** Email hanya pemberitahuan singkat + tautan ke inbox; tidak memuat parameter. Dimatikan secara bawaan (ntf.email_enabled). */
class EmailChannel implements NotificationChannel
{
    public function name(): string
    {
        return 'email';
    }

    public function send(InboxMessage $message, User $recipient): void
    {
        Mail::to($recipient->email)->send((new NotificationMail($message))->locale($recipient->preferredLocale()));
    }
}
