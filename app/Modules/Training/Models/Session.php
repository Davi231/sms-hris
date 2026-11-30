<?php

namespace App\Modules\Training\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Session extends Model
{
    protected $table = 'trn_sessions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['course_id' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'session_id');
    }
}
