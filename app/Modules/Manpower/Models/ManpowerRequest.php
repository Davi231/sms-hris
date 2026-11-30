<?php

namespace App\Modules\Manpower\Models;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Permintaan tenaga. Sebagai Approvable: pembuat = pengubah terakhir (persetujuan butuh orang kedua). Scope: proyek, site (bila ada), wilayah site.
 * Permintaan tanpa site hanya terjangkau scope proyek atau company. Tidak pernah dihapus.
 */
class ManpowerRequest extends Model implements Approvable, ScopedResource
{
    /** Permintaan yang masih "memesan" kursi. */
    public const OPEN = ['in_review', 'approved'];

    /** Penggantian dengan status ini tidak memindahkan kursi dari permintaan asal. */
    public const DEAD = ['rejected', 'cancelled'];

    public const STATUSES = ['draft', 'in_review', 'returned', 'rejected', 'cancelled', 'approved', 'closed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['project_id' => 'integer', 'position_id' => 'integer', 'site_id' => 'integer', 'quantity' => 'integer', 'parent_request_id' => 'integer', 'replaced_assignment_id' => 'integer',
            'version' => 'integer', 'target_date' => 'date', 'approved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_request_id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(self::class, 'parent_request_id');
    }

    public function replacedAssignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'replaced_assignment_id');
    }

    public function fills(): HasMany
    {
        return $this->hasMany(ManpowerFill::class, 'request_id')->orderBy('id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ManpowerChange::class, 'request_id')->orderByDesc('id');
    }

    /** Nomor acuan (MAN → ATS). */
    public function number(): string
    {
        return 'MPR-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status') === 'closed' ? 'approved' : $this->getAttribute('status');
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        $region = $this->site_id ? $this->site?->region_id : null;

        return ['project' => $this->project_id ? [$this->project_id] : [], 'site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [$region] : []];
    }
}
