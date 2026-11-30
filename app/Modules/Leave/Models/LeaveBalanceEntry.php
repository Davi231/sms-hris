<?php

namespace App\Modules\Leave\Models;

use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;

/** Satu mutasi saldo. Append-only: koreksi menambah baris. */
class LeaveBalanceEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['balance_id' => 'integer', 'entitled' => 'integer', 'reserved' => 'integer', 'used' => 'integer', 'request_id' => 'integer', 'actor_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn (self $row) => throw RecordLockedException::for($row));
        static::deleting(fn (self $row) => throw RecordLockedException::for($row));
    }
}
