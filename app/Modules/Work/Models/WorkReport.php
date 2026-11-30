<?php

namespace App\Modules\Work\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Laporan kerja satu karyawan untuk satu template pada satu tanggal kerja. Tidak pernah dihapus. */
class WorkReport extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['draft', 'in_review', 'returned', 'approved', 'rejected'];

    /** Masih dapat diisi pemiliknya. */
    public const EDITABLE = ['draft', 'returned'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'template_id' => 'integer', 'template_version_id' => 'integer',
            'revision' => 'integer', 'work_date' => 'date', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->active_key = $row->getAttribute('status') === 'rejected' ? null : $row->employee_id.':'.$row->template_id.':'.$row->work_date->toDateString();
        });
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

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'template_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'template_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WorkReportVersion::class, 'report_id')->orderBy('revision');
    }

    public function current(): WorkReportVersion
    {
        return WorkReportVersion::query()->where('report_id', $this->id)->where('revision', $this->revision)->firstOrFail();
    }

    public function number(): string
    {
        return 'WR-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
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
        return $this->revision;
    }

    public function scopeAttributes(): array
    {
        return app(EmployeeRecordScope::class)->attributes($this->employee, $this->project_id, $this->site_id);
    }
}
