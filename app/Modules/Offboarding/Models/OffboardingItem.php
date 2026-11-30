<?php

namespace App\Modules\Offboarding\Models;

use Illuminate\Database\Eloquent\Model;

class OffboardingItem extends Model
{
    protected $table = 'off_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['case_id' => 'integer', 'reference_id' => 'integer', 'done_at' => 'datetime'];
    }
}
