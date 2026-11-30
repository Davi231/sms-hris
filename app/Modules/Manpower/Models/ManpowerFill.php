<?php

namespace App\Modules\Manpower\Models;

use App\Modules\Assignment\Models\Assignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tautan penempatan ke permintaan. Melepas = mengisi unlinked_at; baris tidak dihapus. */
class ManpowerFill extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['request_id' => 'integer', 'assignment_id' => 'integer', 'linked_at' => 'datetime', 'unlinked_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ManpowerRequest::class, 'request_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }
}
