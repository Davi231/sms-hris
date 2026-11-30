<?php

namespace App\Modules\Contract\Models;

use App\Support\Approval\Approvable;
use App\Support\Concerns\RecordLockedException;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Versi template; setelah disahkan isinya tidak berubah (BR-CTR). Scope: perusahaan. */
class TemplateVersion extends Model implements Approvable, ScopedResource
{
    protected $table = 'ctr_template_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'version' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $row) {
            if ($row->getRawOriginal('status') === 'approved' && $row->isDirty('body')) {
                throw RecordLockedException::for($row);
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ContractTemplate::class, 'template_id');
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status');
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        return [];
    }
}
