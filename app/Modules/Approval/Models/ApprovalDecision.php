<?php

namespace App\Modules\Approval\Models;

use App\Modules\Approval\Exceptions\DecisionImmutableException;
use Illuminate\Database\Eloquent\Model;

/** Keputusan append-only (aktor, atas nama, alasan, waktu, versi transaksi). */
class ApprovalDecision extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['via_fallback' => 'boolean', 'decided_at' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $d) => $d->created_at ??= now());
        static::updating(fn () => throw DecisionImmutableException::make());
        static::deleting(fn () => throw DecisionImmutableException::make());
    }
}
