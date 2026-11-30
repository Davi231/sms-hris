<?php

namespace App\Modules\Shift\Models;

use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Perubahan jadwal tanggal yang sudah lewat, menunggu persetujuan orang kedua (SHF.review). Tidak pernah dihapus. */
class ShiftCorrection extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['project_id' => 'integer', 'site_id' => 'integer', 'version' => 'integer', 'from_date' => 'date', 'to_date' => 'date', 'approved_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ShiftEntry::class, 'correction_id')->orderBy('work_date')->orderBy('id');
    }

    public function number(): string
    {
        return 'SHC-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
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
        $region = $this->site?->region_id;

        return ['project' => [$this->project_id], 'site' => [$this->site_id], 'region' => $region ? [$region] : []];
    }
}
