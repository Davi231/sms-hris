<?php

namespace App\Modules\Notification;

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;

/** Jumlah pesan belum dibaca untuk lencana lonceng. Terdaftar `scoped`: dihitung sekali per request/pekerjaan. */
class Inbox
{
    /** @var array<int, int> */
    private array $memo = [];

    public function unreadCount(User $user): int
    {
        return $this->memo[$user->getKey()] ??= InboxMessage::query()->where('recipient_id', $user->getKey())->whereNull('read_at')->count();
    }
}
