<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ATT-003 permintaan koreksi: berlaku hanya setelah disetujui orang kedua (ATT.review). Tidak pernah dihapus. */
class AttendanceCorrection extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'record_id' => 'integer', 'version' => 'integer',
            'work_date' => 'date', 'requested_in_at' => 'datetime', 'requested_out_at' => 'datetime', 'approved_at' => 'datetime'];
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

    public function number(): string
    {
        return 'ATC-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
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
        $owner = $this->employee?->user_id;

        return ['project' => [$this->project_id], 'site' => [$this->site_id], 'region' => $region ? [$region] : []] + ($owner ? ['owner_user_id' => $owner] : []);
    }
}
