<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Absensi satu tanggal kerja. Jam jadwal disalin dari versi jadwal yang berlaku saat kejadian (aturan 3). Tidak pernah dihapus. */
class AttendanceRecord extends Model implements ScopedResource
{
    public const STATES = ['open', 'complete', 'validated', 'rejected'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'shift_entry_id' => 'integer', 'break_minutes' => 'integer',
            'work_date' => 'date', 'scheduled_start' => 'datetime', 'scheduled_end' => 'datetime', 'clock_in_at' => 'datetime', 'clock_out_at' => 'datetime', 'exceptions' => 'array',
            'needs_review' => 'boolean', 'reviewed_by' => 'integer', 'reviewed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function shiftEntry(): BelongsTo
    {
        return $this->belongsTo(ShiftEntry::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class, 'record_id')->orderBy('id');
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;
        $owner = $this->employee?->user_id;

        return ['project' => [$this->project_id], 'site' => [$this->site_id], 'region' => $region ? [$region] : []] + ($owner ? ['owner_user_id' => $owner] : []);
    }
}
