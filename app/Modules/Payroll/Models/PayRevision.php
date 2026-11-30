<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

/** Salinan input, hasil, dan pembayaran sebelum diganti atau dibatalkan. Hanya ditambah (aturan 9, FR-08: hitung ulang dapat diaudit). */
class PayRevision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'pay_revisions';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Arsip payroll tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Arsip payroll tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['period_id' => 'integer', 'revision' => 'integer', 'data' => 'encrypted:array', 'actor_id' => 'integer'];
    }
}
