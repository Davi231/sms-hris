<?php

namespace App\Modules\Notification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(InboxMessage::class, 'message_id');
    }
}
