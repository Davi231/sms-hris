<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lowongan (ATS-001). Scope: proyek, site, wilayah site, atau penugasan per lowongan (`resource:vacancy`). Tidak pernah dihapus. */
class Vacancy extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['draft', 'in_review', 'returned', 'rejected', 'published', 'closed', 'cancelled'];

    public const EDITABLE = ['draft', 'returned'];

    /** Masih memesan jumlah pada permintaan tenaga. */
    public const ACTIVE = ['draft', 'in_review', 'returned', 'published'];

    protected $table = 'ats_vacancies';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['manpower_request_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'position_id' => 'integer', 'quantity' => 'integer', 'created_by' => 'integer',
            'last_edited_by' => 'integer', 'opens_on' => 'date', 'closes_on' => 'date', 'published_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function manpowerRequest(): BelongsTo
    {
        return $this->belongsTo(ManpowerRequest::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Terlihat publik dan menerima lamaran: terbit dan hari ini (WIB) di antara tanggal buka dan tutup. */
    public function scopeOpen(Builder $query): void
    {
        $today = BusinessDate::today();
        $query->where('status', 'published')->whereDate('opens_on', '<=', $today)->whereDate('closes_on', '>=', $today);
    }

    public function isOpen(): bool
    {
        $today = BusinessDate::today();

        return $this->getAttribute('status') === 'published' && $this->opens_on->toDateString() <= $today && $this->closes_on->toDateString() >= $today;
    }

    /** Terbit tetapi tanggal tutupnya sudah lewat: ditampilkan "ditutup" di Management. */
    public function expired(): bool
    {
        return $this->getAttribute('status') === 'published' && $this->closes_on->toDateString() < BusinessDate::today();
    }

    public function number(): string
    {
        return 'VAC-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status');
    }

    public function scopeAttributes(): array
    {
        $region = $this->site_id ? Site::query()->whereKey($this->site_id)->value('region_id') : null;

        return ['project' => [$this->project_id], 'site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [(int) $region] : [], 'resource' => $this->id ? ['vacancy' => [$this->id]] : []];
    }
}
