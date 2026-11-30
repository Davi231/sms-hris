<?php

namespace App\Modules\Manpower\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Riwayat permintaan tenaga (append-only). */
class ManpowerChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['summary' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat permintaan tenaga bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Riwayat permintaan tenaga bersifat append-only.'));
    }
}
