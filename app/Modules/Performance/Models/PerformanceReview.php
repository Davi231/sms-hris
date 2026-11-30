<?php

namespace App\Modules\Performance\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penilaian kinerja satu karyawan untuk satu bulan (WF-PER). Tidak pernah dihapus. */
class PerformanceReview extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['draft', 'submitted', 'reviewed', 'returned', 'approved', 'published'];

    /** Reviewer dapat mengisi. */
    public const ASSESSABLE = ['submitted', 'returned'];

    protected $table = 'per_reviews';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'kpi_assessment_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'revision' => 'integer',
            'published_revision' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer', 'period_start' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ReviewVersion::class, 'review_id')->orderBy('revision');
    }

    public function current(): ReviewVersion
    {
        return ReviewVersion::query()->where('review_id', $this->id)->where('revision', $this->revision)->firstOrFail();
    }

    public function publishedVersion(): ?ReviewVersion
    {
        return $this->published_revision === null ? null : ReviewVersion::query()->where('review_id', $this->id)->where('revision', $this->published_revision)->first();
    }

    public function number(): string
    {
        return 'PR-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    /** Status menurut mesin persetujuan: yang sedang diisi reviewer = draf; yang sudah direviu = menunggu keputusan. */
    public function status(): string
    {
        $status = $this->getAttribute('status');

        return ['submitted' => 'draft', 'reviewed' => 'in_review'][$status] ?? $status;
    }

    public function approvalVersion(): int
    {
        return $this->revision;
    }

    public function scopeAttributes(): array
    {
        return app(EmployeeRecordScope::class)->attributes($this->employee, $this->project_id, $this->site_id);
    }
}
