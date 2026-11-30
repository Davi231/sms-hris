<?php

namespace App\Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;

/** Kategori tiket dan antrean tujuannya. Dinonaktifkan lewat status, tidak dihapus. SLA kosong = belum ditetapkan (TODO-DEC-07). */
class TicketCategory extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $table = 'hlp_categories';

    protected $fillable = ['code', 'name', 'queue', 'default_priority', 'first_response_hours', 'resolve_hours', 'status'];

    protected function casts(): array
    {
        return ['first_response_hours' => 'integer', 'resolve_hours' => 'integer'];
    }
}
