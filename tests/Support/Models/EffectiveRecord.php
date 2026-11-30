<?php

namespace Tests\Support\Models;

use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;

/** Model uji sementara (pengganti struktur gaji/shift/lokasi). */
class EffectiveRecord extends Model
{
    use HasEffectiveDating;

    protected $table = 'guard_effective_records';

    protected $guarded = [];

    public $timestamps = false;
}
