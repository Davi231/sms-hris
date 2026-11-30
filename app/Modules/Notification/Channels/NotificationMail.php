<?php

namespace App\Modules\Notification\Channels;

use App\Modules\Notification\Models\InboxMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NotificationMail extends Mailable
{
    public function __construct(public readonly InboxMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("ntf::ntf.events.{$this->message->event_key}.title"));
    }

    public function content(): Content
    {
        return new Content(view: 'ntf::mail.generic', with: ['title' => __("ntf::ntf.events.{$this->message->event_key}.title"), 'url' => route('inbox.index')]);
    }
}
