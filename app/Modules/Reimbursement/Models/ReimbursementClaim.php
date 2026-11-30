<?php

namespace App\Modules\Reimbursement\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Support\Approval\Approvable;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Klaim biaya. Status pembayaran dibedakan dari persetujuan; klaim tidak pernah dihapus. */
class ReimbursementClaim extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['draft', 'in_review', 'returned', 'approved', 'rejected', 'cancelled', 'payment_pending', 'paid'];

    protected $table = 'rei_claims';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'category_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'amount' => 'integer', 'version' => 'integer', 'pay_period_id' => 'integer',
            'expense_date' => 'date', 'paid_at' => 'datetime', 'approved_at' => 'datetime', 'flags' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClaimCategory::class, 'category_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'pay_period_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ClaimVersion::class, 'claim_id')->orderByDesc('version');
    }

    public function number(): string
    {
        return 'REI-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    /** Status persetujuan bersama; tahap pembayaran tetap berarti disetujui. */
    public function status(): string
    {
        $status = $this->getAttribute('status');

        return in_array($status, ['payment_pending', 'paid'], true) ? 'approved' : $status;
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
