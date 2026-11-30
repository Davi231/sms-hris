<?php

namespace App\Modules\Form\Models;

use App\Modules\Form\Enums\FieldType;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Field satu versi. Mengikuti kunci versinya: field versi terbit tidak dapat ditambah, diubah, atau dihapus. */
class FormField extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['version_id' => 'integer', 'type' => FieldType::class, 'required' => 'boolean', 'options' => 'array', 'max_length' => 'integer', 'min_photos' => 'integer', 'max_photos' => 'integer',
            'position' => 'integer', 'min_value' => 'float', 'max_value' => 'float'];
    }

    protected static function booted(): void
    {
        $guard = function (self $field): void {
            if (FormTemplateVersion::query()->whereKey($field->version_id)->whereNotNull('locked_at')->exists()) {
                throw RecordLockedException::for($field);
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'version_id');
    }
}
