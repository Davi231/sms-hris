<?php

namespace App\Modules\Attendance\Models;

use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bukti satu kejadian clock in/out. Append-only: koreksi menambah kejadian baru. */
class AttendanceEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['record_id' => 'integer', 'occurred_at' => 'datetime', 'accuracy_m' => 'integer', 'distance_m' => 'integer', 'geofence_id' => 'integer', 'radius_m' => 'integer', 'correction_id' => 'integer', 'actor_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn (self $row) => throw RecordLockedException::for($row));
        static::deleting(fn (self $row) => throw RecordLockedException::for($row));
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }
}
