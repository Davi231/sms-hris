<?php

namespace App\Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat status tiket (append-only). */
class TicketEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hlp_events';

    protected $fillable = ['ticket_id', 'user_id', 'action', 'from_status', 'to_status', 'reason'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Riwayat tiket tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Riwayat tiket tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['reason' => 'encrypted'];
    }
}
