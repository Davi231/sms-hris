<?php

namespace App\Modules\Shift\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftTemplateVersion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'version' => 'integer', 'break_minutes' => 'integer', 'effective_from' => 'date'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'template_id');
    }

    public function crossesMidnight(): bool
    {
        return $this->end_time <= $this->start_time;
    }

    /** Lama shift dari mulai sampai selesai (termasuk istirahat). */
    public function durationMinutes(): int
    {
        return (self::minutes($this->end_time) - self::minutes($this->start_time) + 1440) % 1440;
    }

    public static function minutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }
}
