<?php

namespace App\Modules\Contract\Models;

use App\Modules\Employee\Models\Employee;
use App\Support\Approval\Approvable;
use App\Support\Concerns\RecordLockedException;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Scope\ScopedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu kontrak. Dokumen final (setelah disetujui) tidak dapat ditimpa; revisi = kontrak baru. Isi dan data disimpan terenkripsi. */
class Contract extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['generated', 'in_review', 'returned', 'approved', 'sent', 'signed', 'terminated', 'cancelled'];

    /** Kolom yang membeku setelah kontrak disetujui. */
    public const FROZEN = ['employee_id', 'template_version_id', 'number', 'start_date', 'end_date', 'salary_amount', 'data', 'body'];

    protected $table = 'ctr_contracts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'template_id' => 'integer', 'template_version_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer',
            'start_date' => 'date', 'end_date' => 'date', 'signed_on' => 'date', 'terminated_on' => 'date', 'locked_at' => 'datetime', 'sent_at' => 'datetime', 'reminded_at' => 'datetime',
            'data' => 'encrypted:array', 'body' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $row) {
            if ($row->getRawOriginal('locked_at') !== null && $row->isDirty(self::FROZEN)) {
                throw RecordLockedException::for($row);
            }
        });
        static::deleting(fn (self $row) => throw RecordLockedException::for($row));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ContractTemplate::class, 'template_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'template_version_id');
    }

    /** Status tampilan: kontrak bertanda tangan menjadi aktif atau berakhir menurut tanggal. Yang belum ditandatangani bukan kontrak aktif. */
    public function displayStatus(): string
    {
        $status = $this->getAttribute('status');

        if ($status !== 'signed') {
            return $status;
        }

        $today = BusinessDate::today();

        if ($this->end_date !== null && $this->end_date->toDateString() < $today) {
            return 'expired';
        }

        return $this->start_date->toDateString() <= $today ? 'active' : 'signed';
    }

    public function label(): string
    {
        return $this->number ?? 'DRAFT-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        $status = $this->getAttribute('status');

        return $status === 'generated' ? 'draft' : $status;
    }

    public function scopeAttributes(): array
    {
        return app(EmployeeRecordScope::class)->attributes($this->employee, $this->project_id, $this->site_id);
    }
}
