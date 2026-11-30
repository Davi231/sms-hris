<?php

namespace App\Modules\Client\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat status klien; append-only. */
class ClientStatusChange extends Model
{
    protected $table = 'client_status_history';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->created_at ??= now());
        static::updating(fn () => throw new \RuntimeException('Riwayat status klien tidak dapat diubah.'));
        static::deleting(fn () => throw new \RuntimeException('Riwayat status klien tidak dapat dihapus.'));
    }
}
