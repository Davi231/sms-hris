<?php

namespace App\Modules\Shift\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu tindakan publikasi (langsung atau hasil persetujuan koreksi). */
class ShiftPublication extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['actor_id' => 'integer', 'entry_count' => 'integer', 'correction_id' => 'integer', 'from_date' => 'date', 'to_date' => 'date', 'published_at' => 'datetime'];
    }
}
