<?php

namespace App\Modules\Document\Models;

use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dokumen logis. Dinonaktifkan lewat status `archived`, tidak pernah dihapus (aturan 9). Scope diambil dari atribut pemiliknya. */
class Document extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['retention_until' => 'date'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function current(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    public function scopeAttributes(): array
    {
        return array_filter([
            'unit' => $this->unit_id, 'region' => $this->region_id, 'project' => $this->project_id, 'site' => $this->site_id, 'owner_user_id' => $this->owner_user_id,
        ], fn ($v) => $v !== null);
    }
}
