<?php

namespace App\Modules\Work\Models;

use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto bukti milik satu revisi; hanya dapat ditambah atau dilepas selama revisi itu draf. */
class WorkReportPhoto extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['version_id' => 'integer'];
    }

    protected static function booted(): void
    {
        $guard = function (self $photo): void {
            if (WorkReportVersion::query()->whereKey($photo->version_id)->where('status', '!=', 'draft')->exists()) {
                throw RecordLockedException::for($photo);
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkReportVersion::class, 'version_id');
    }
}
