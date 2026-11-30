<?php

namespace App\Modules\Kpi\Models;

use App\Support\Concerns\Lockable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Versi template: setelah aktif atau dibuang terkunci; perubahan selalu versi baru (BR-KPI). */
class KpiTemplateVersion extends Model
{
    use Lockable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'version' => 'integer', 'activated_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->open_key = ($row->status ?? 'draft') === 'draft' ? (string) $row->template_id : null;
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'template_id');
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(KpiIndicator::class, 'version_id')->orderBy('position')->orderBy('id');
    }
}
