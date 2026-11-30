<?php

namespace App\Modules\Site\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Riwayat perubahan site (append-only). */
class SiteChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['summary' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat site bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Riwayat site bersifat append-only.'));
    }
}
