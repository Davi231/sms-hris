<?php

namespace App\Modules\Notification\Channels;

class ChannelRegistry
{
    /** @var array<string, NotificationChannel> */
    private array $channels = [];

    public function __construct()
    {
        $this->extend(new EmailChannel);
    }

    public function extend(NotificationChannel $channel): void
    {
        $this->channels[$channel->name()] = $channel;
    }

    public function get(string $name): ?NotificationChannel
    {
        return $this->channels[$name] ?? null;
    }
}
