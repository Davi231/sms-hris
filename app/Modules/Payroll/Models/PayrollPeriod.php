<?php

namespace App\Modules\Payroll\Models;

use App\Support\Approval\Approvable;
use App\Support\Concerns\Lockable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Periode (batch) payroll. Scope: perusahaan atau penugasan `resource:batch`. Terkunci setelah ditutup. */
class PayrollPeriod extends Model implements Approvable, ScopedResource
{
    use Lockable;

    public const STATUSES = ['open', 'cutoff', 'calculated', 'reviewed', 'in_review', 'approved', 'payment_pending', 'paid', 'reconciled', 'closed'];

    /** Sudah disetujui: hasil beku. */
    public const FINAL = ['approved', 'payment_pending', 'paid', 'reconciled', 'closed'];

    protected $table = 'pay_periods';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['source_id' => 'integer', 'revision' => 'integer', 'period_start' => 'date', 'period_end' => 'date', 'cutoff_at' => 'datetime', 'calculated_by' => 'integer', 'reviewed_by' => 'integer',
            'approved_at' => 'datetime', 'published_at' => 'datetime', 'locked_at' => 'datetime', 'created_by' => 'integer', 'last_edited_by' => 'integer'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    /**
     * Pasti tidak akan membayar karyawan ini: periode tidak bisa dibuka kembali (sudah ada pembayaran, terbit, atau lewat tahap bayar) dan
     * karyawan itu tidak punya hasil yang dapat dibayar.
     */
    public function willNeverPay(int $employeeId): bool
    {
        $status = $this->getAttribute('status');
        $final = in_array($status, ['paid', 'reconciled', 'closed'], true) || ($this->published_at !== null && in_array($status, self::FINAL, true))
            || Payment::query()->where('period_id', $this->id)->where('status', 'paid')->exists();
        $result = PayResult::query()->where('period_id', $this->id)->where('employee_id', $employeeId)->first();

        return $final && ! ($result !== null && $result->getAttribute('status') === 'ok' && (float) $result->net > 0);
    }

    public function results(): HasMany
    {
        return $this->hasMany(PayResult::class, 'period_id')->orderBy('employee_id');
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        $status = $this->getAttribute('status');

        return $status === 'reviewed' ? 'draft' : $status;
    }

    public function approvalVersion(): int
    {
        return $this->revision;
    }

    public function scopeAttributes(): array
    {
        return ['resource' => ['batch' => [$this->id]]];
    }
}
