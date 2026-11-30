<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/** Tarif jasa bertanggal efektif per proyek. Hanya ditambah; tarif lama tetap dipakai invoice yang sudah ada. Bukan gaji karyawan. */
class Rate extends Model
{
    public const UNITS = ['person_month', 'person_day'];

    protected $table = 'bil_rates';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Tarif tidak diubah; buat versi bertanggal efektif baru.'));
        static::deleting(fn () => throw new \LogicException('Tarif tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['project_id' => 'integer', 'position_id' => 'integer', 'rate' => 'integer', 'effective_from' => 'date'];
    }
}
