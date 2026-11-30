<?php

namespace App\Modules\Form\Models;

use App\Support\Concerns\Lockable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Versi template (BR-FRM): setelah terbit atau dibuang terkunci; perubahan selalu versi baru. */
class FormTemplateVersion extends Model
{
    use Lockable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'version' => 'integer', 'effective_from' => 'date', 'published_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->open_key = ($row->status ?? 'draft') === 'draft' ? (string) $row->template_id : null;
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'template_id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class, 'version_id')->orderBy('position')->orderBy('id');
    }
}
