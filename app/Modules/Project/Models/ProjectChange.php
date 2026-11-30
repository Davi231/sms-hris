<?php

namespace App\Modules\Project\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat perubahan proyek; append-only. */
class ProjectChange extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['summary' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->created_at ??= now());
        static::updating(fn () => throw new \RuntimeException('Riwayat proyek tidak dapat diubah.'));
        static::deleting(fn () => throw new \RuntimeException('Riwayat proyek tidak dapat dihapus.'));
    }
}
