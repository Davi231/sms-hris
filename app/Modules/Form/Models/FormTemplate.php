<?php

namespace App\Modules\Form\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template laporan. Dipensiunkan lewat status; tidak dihapus. */
class FormTemplate extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    public const STATUSES = ['draft', 'published', 'retired'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['retired_on' => 'date'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormTemplateVersion::class, 'template_id')->orderBy('version');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(FormAssignment::class, 'template_id');
    }

    public function draft(): ?FormTemplateVersion
    {
        return $this->versions()->where('status', 'draft')->first();
    }

    /** Versi yang berlaku pada tanggal itu: terbit dengan tanggal efektif terakhir yang sudah mulai (tanggal sama: versi lebih baru). */
    public function versionOn(string $date): ?FormTemplateVersion
    {
        return FormTemplateVersion::query()->where('template_id', $this->id)->where('status', 'published')->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    /** Dipensiunkan pada atau sebelum tanggal itu. */
    public function retiredBy(string $date): bool
    {
        return $this->retired_on !== null && $this->retired_on->toDateString() <= $date;
    }
}
