<?php

namespace App\Modules\Offboarding\Models;

use App\Modules\Employee\Models\Employee;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proses keluar. Riwayat dipertahankan; tidak ada hapus (OFF-004). */
class OffboardingCase extends Model implements Approvable, ScopedResource
{
    public const TYPES = ['resign', 'end_contract', 'termination', 'other'];

    public const STATUSES = ['draft', 'in_review', 'returned', 'rejected', 'cancelled', 'clearance', 'settlement', 'offboarded', 'archived'];

    /** Tahap sesudah disetujui yang masih berjalan. */
    public const RUNNING = ['clearance', 'settlement'];

    protected $table = 'off_cases';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'version' => 'integer', 'effective_date' => 'date', 'access_revoked_at' => 'datetime',
            'settlement_reviewed_at' => 'datetime', 'offboarded_at' => 'datetime', 'archived_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OffboardingItem::class, 'case_id')->orderBy('id');
    }

    public function number(): string
    {
        return 'OFF-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        $status = $this->getAttribute('status');

        return in_array($status, ['clearance', 'settlement', 'offboarded', 'archived'], true) ? 'approved' : $status;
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
