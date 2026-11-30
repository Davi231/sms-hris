<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan audit append-only. Tidak ada update/delete: dijaga di model (di sini),
 * query massal (newEloquentBuilder), dan trigger MySQL (migrasi).
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'critical' => 'boolean',
            'scope' => 'array',
            'metadata' => 'array',
            'object_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw AuditImmutableException::make());
        static::deleting(fn () => throw AuditImmutableException::make());
    }

    public function newEloquentBuilder($query): Builder
    {
        return new class($query) extends Builder
        {
            public function update(array $values)
            {
                throw AuditImmutableException::make();
            }

            public function delete()
            {
                throw AuditImmutableException::make();
            }

            public function forceDelete()
            {
                throw AuditImmutableException::make();
            }
        };
    }
}
