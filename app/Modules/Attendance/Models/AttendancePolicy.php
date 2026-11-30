<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePolicy extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['site_id' => 'integer', 'version' => 'integer', 'selfie_required' => 'boolean', 'effective_from' => 'date'];
    }
}
