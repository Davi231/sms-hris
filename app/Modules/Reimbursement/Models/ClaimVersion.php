<?php

namespace App\Modules\Reimbursement\Models;

use Illuminate\Database\Eloquent\Model;

/** Isi pengajuan sebelum diajukan ulang. Hanya ditambah (aturan 9); berkas buktinya tetap disimpan. */
class ClaimVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'rei_claim_versions';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Riwayat klaim tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Riwayat klaim tidak dapat dihapus.'));
    }

    protected function casts(): array
    {
        return ['claim_id' => 'integer', 'version' => 'integer', 'amount' => 'integer', 'expense_date' => 'date', 'flags' => 'array'];
    }
}
