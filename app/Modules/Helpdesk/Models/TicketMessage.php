<?php

namespace App\Modules\Helpdesk\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Percakapan tiket. Hanya ditambah; isi disimpan terenkripsi. */
class TicketMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hlp_messages';

    protected $fillable = ['ticket_id', 'user_id', 'from_agent', 'body', 'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_sha256'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Pesan tiket tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Pesan tiket tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['from_agent' => 'boolean', 'body' => 'encrypted'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
