<?php

namespace App\Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequestDay extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'employee_id' => 'integer', 'version' => 'integer', 'date' => 'date'];
    }
}
