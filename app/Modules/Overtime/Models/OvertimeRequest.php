<?php

namespace App\Modules\Overtime\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lembur (WF-OVT Requested → Approved → Realized → Verified → Exported). Tidak pernah dihapus. */
class OvertimeRequest extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['in_review', 'approved', 'realized', 'verified', 'exported', 'declined', 'returned', 'rejected', 'cancelled'];

    /** Status yang masih "memesan" jamnya (tidak boleh ditumpuk lembur lain). */
    public const LIVE = ['in_review', 'approved', 'realized', 'verified', 'exported'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'planned_minutes' => 'integer', 'flags' => 'array', 'version' => 'integer',
            'counted_minutes' => 'integer', 'excess_minutes' => 'integer', 'verified_minutes' => 'integer', 'export_id' => 'integer', 'work_date' => 'date',
            'planned_start' => 'datetime', 'planned_end' => 'datetime', 'actual_start' => 'datetime', 'actual_end' => 'datetime',
            'realized_at' => 'datetime', 'verified_at' => 'datetime', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function export(): BelongsTo
    {
        return $this->belongsTo(OvertimeExport::class);
    }

    public function number(): string
    {
        return 'OT-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** EX-OVT: realisasi berbeda dari rencana. */
    public function differsFromPlan(): bool
    {
        return $this->counted_minutes !== null && ($this->counted_minutes !== $this->planned_minutes || (int) $this->excess_minutes > 0);
    }

    /** Jam yang diketik orang itu sendiri tidak boleh ia verifikasi (tidak ada self-approval). */
    public function typedManuallyBy(int $userId): bool
    {
        return $this->actual_source === 'manual' && (int) $this->realized_by === $userId;
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    /** Status approval bersama: tahap sesudah disetujui tetap "approved". */
    public function status(): string
    {
        $status = $this->getAttribute('status');

        return in_array($status, ['realized', 'verified', 'exported', 'declined'], true) ? 'approved' : $status;
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        return app(EmployeeRecordScope::class)->attributes($this->employee, $this->project_id, $this->site_id);
    }
}
