<?php

namespace Tests\Support\Models;

use App\Support\Concerns\Lockable;
use Illuminate\Database\Eloquent\Model;

/** Model uji sementara (pengganti periode payroll). Tabel dibuat oleh test. */
class LockablePeriod extends Model
{
    use Lockable;

    protected $table = 'guard_lockable_periods';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['locked_at' => 'datetime'];
    }
}
