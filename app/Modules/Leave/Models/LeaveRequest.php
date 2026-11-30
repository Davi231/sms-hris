<?php

namespace App\Modules\Leave\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Permintaan cuti (LEV-002/003). Tidak pernah dihapus. */
class LeaveRequest extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['in_review', 'approved', 'returned', 'rejected', 'cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'leave_type_id' => 'integer', 'balance_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'days' => 'integer', 'version' => 'integer',
            'start_date' => 'date', 'end_date' => 'date', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function balance(): BelongsTo
    {
        return $this->belongsTo(LeaveBalance::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Tanggal yang dihitung pada versi yang berlaku. */
    public function dates(): HasMany
    {
        return $this->hasMany(LeaveRequestDay::class, 'request_id')->where('version', $this->version);
    }

    public function number(): string
    {
        return 'LV-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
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
        return app(LeaveAccess::class)->attributes($this->employee, $this->project_id, $this->site_id);
    }
}
