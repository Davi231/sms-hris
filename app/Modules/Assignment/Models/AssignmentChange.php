<?php

namespace App\Modules\Assignment\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Riwayat penempatan (append-only). */
class AssignmentChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['summary' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat penempatan bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Riwayat penempatan bersifat append-only.'));
    }
}
