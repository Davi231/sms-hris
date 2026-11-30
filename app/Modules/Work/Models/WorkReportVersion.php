<?php

namespace App\Modules\Work\Models;

use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu revisi laporan. Setelah dikirim, isinya tidak berubah; hanya status dan keputusan. */
class WorkReportVersion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['report_id' => 'integer', 'revision' => 'integer', 'answers' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $row) {
            if ($row->getRawOriginal('status') !== 'draft' && $row->isDirty('answers')) {
                throw RecordLockedException::for($row);
            }
        });

        static::deleting(fn (self $row) => throw RecordLockedException::for($row));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(WorkReport::class, 'report_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(WorkReportPhoto::class, 'version_id')->orderBy('id');
    }
}
