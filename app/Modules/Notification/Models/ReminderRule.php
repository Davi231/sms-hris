<?php

namespace App\Modules\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderRule extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
