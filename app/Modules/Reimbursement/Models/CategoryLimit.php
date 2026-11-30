<?php

namespace App\Modules\Reimbursement\Models;

use Illuminate\Database\Eloquent\Model;

/** Batas per klaim bertanggal efektif. Hanya ditambah. */
class CategoryLimit extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'rei_category_limits';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Batas tidak diubah; buat versi bertanggal efektif baru.'));
        static::deleting(fn () => throw new \LogicException('Batas tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['category_id' => 'integer', 'limit_amount' => 'integer', 'effective_from' => 'date'];
    }
}
