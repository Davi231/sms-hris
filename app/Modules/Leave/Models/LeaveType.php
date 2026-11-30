<?php

namespace App\Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;

/** LEV-001. Berlaku seluruh perusahaan; kode tetap. Tidak dihapus. */
class LeaveType extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['uses_balance' => 'boolean', 'requires_attachment' => 'boolean', 'is_paid' => 'boolean', 'deactivated_at' => 'datetime'];
    }
}
