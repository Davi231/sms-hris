<?php

namespace App\Modules\Kpi\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Penilaian KPI satu karyawan untuk satu bulan (WF-KPI). Tidak pernah dihapus. */
class KpiAssessment extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['assigned', 'calculated', 'in_review', 'returned', 'final', 'cancelled'];

    /** Target, nilai manual, dan perhitungan masih boleh diubah. */
    public const EDITABLE = ['assigned', 'calculated', 'returned'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'template_id' => 'integer', 'template_version_id' => 'integer',
            'revision' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer', 'period_start' => 'date', 'period_end' => 'date', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->active_key = $row->getAttribute('status') === 'cancelled' ? null : $row->employee_id.':'.$row->period;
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
        return $this->belongsTo(KpiTemplate::class, 'template_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(KpiTemplateVersion::class, 'template_version_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(KpiTarget::class, 'assessment_id')->orderBy('indicator_id')->orderBy('version');
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(KpiInput::class, 'assessment_id')->orderBy('id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(KpiResult::class, 'assessment_id')->orderBy('revision');
    }

    public function latestResult(): ?KpiResult
    {
        return $this->revision === 0 ? null : KpiResult::query()->where('assessment_id', $this->id)->where('revision', $this->revision)->first();
    }

    /** Target yang dipakai periode ini per indikator: tanggal efektif terakhir, lalu versi tertinggi. @return array<int, KpiTarget> */
    public function effectiveTargets(): array
    {
        return KpiTarget::query()->where('assessment_id', $this->id)->whereDate('effective_from', '<=', $this->period_end->toDateString())
            ->orderBy('effective_from')->orderBy('version')->get()->keyBy('indicator_id')->all();
    }

    public function number(): string
    {
        return 'KPI-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    /** Status menurut mesin persetujuan: yang sudah dihitung siap diajukan sama seperti draf. */
    public function status(): string
    {
        $status = $this->getAttribute('status');

        return $status === 'calculated' ? 'draft' : $status;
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
