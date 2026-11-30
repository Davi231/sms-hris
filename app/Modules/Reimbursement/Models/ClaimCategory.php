<?php

namespace App\Modules\Reimbursement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kategori klaim. Dinonaktifkan lewat status. Batas disimpan bertanggal efektif; kosong = belum ditetapkan (TODO-DEC-04). */
class ClaimCategory extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $table = 'rei_categories';

    protected $fillable = ['code', 'name', 'status'];

    public function limits(): HasMany
    {
        return $this->hasMany(CategoryLimit::class, 'category_id')->orderBy('effective_from')->orderBy('id');
    }

    /** Batas yang berlaku pada tanggal biaya; null = tanpa batas yang ditetapkan. */
    public function limitOn(string $date): ?int
    {
        return $this->limits()->whereDate('effective_from', '<=', $date)->reorder()->orderByDesc('effective_from')->orderByDesc('id')->first()?->limit_amount;
    }
}
