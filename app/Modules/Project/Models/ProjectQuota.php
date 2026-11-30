<?php

namespace App\Modules\Project\Models;

use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu versi kuota (proyek, posisi, site opsional) mulai tanggal efektif. Baris tidak diubah setelah aktif; kuota baru = versi baru. */
class ProjectQuota extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'approved_at' => 'datetime', 'version' => 'integer', 'quota' => 'integer'];
    }

    public static function slotKey(int $positionId, ?int $siteId): string
    {
        return $positionId.':'.($siteId ?? 0);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status') === 'active' ? 'approved' : $this->getAttribute('status');
    }

    public function isOpen(): bool
    {
        return in_array($this->getAttribute('status'), ['draft', 'returned', 'in_review'], true);
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        return ['project' => [$this->project_id]];
    }
}
