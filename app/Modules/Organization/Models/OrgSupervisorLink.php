<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\IsApprovableChange;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu versi atasan seorang bawahan: berlaku dari tanggal efektif sampai versi berikutnya. Tidak ada baris yang dihapus atau diubah setelah aktif. */
class OrgSupervisorLink extends Model implements Approvable, ScopedResource
{
    use IsApprovableChange;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'approved_at' => 'datetime'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    public function scopeAttributes(): array
    {
        return ['subject_user_id' => $this->subject_user_id];
    }

    /** Perubahan atasan yang masih terbuka (draf, menunggu, dikembalikan): dasar versi formulir atasan (UX-14). */
    public static function openChanges(): Collection
    {
        return self::query()->whereIn('status', ['draft', 'in_review', 'returned'])->get();
    }
}
