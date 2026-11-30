<?php

namespace App\Modules\Overtime\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OvertimeExport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['item_count' => 'integer', 'total_minutes' => 'integer', 'actor_id' => 'integer', 'from_date' => 'date', 'to_date' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class, 'export_id')->orderBy('work_date')->orderBy('id');
    }
}
