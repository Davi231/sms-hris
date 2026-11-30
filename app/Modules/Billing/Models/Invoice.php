<?php

namespace App\Modules\Billing\Models;

use App\Modules\Project\Models\Project;
use App\Support\Approval\Approvable;
use App\Support\Concerns\RecordLockedException;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Invoice jasa. Sesudah terbit isinya tidak berubah; koreksi lewat invoice adjustment (EX-BIL). */
class Invoice extends Model implements Approvable, ScopedResource
{
    public const STATUSES = ['draft', 'calculated', 'reviewed', 'in_review', 'returned', 'approved', 'issued', 'paid', 'void'];

    /** Isi masih boleh diubah. */
    public const EDITABLE = ['draft', 'calculated', 'reviewed', 'returned'];

    private const FINAL_COLUMNS = ['status', 'paid_at', 'payment_reference', 'void_reason', 'regular_key', 'updated_at'];

    protected $table = 'bil_invoices';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (self $invoice) {
            if (in_array($invoice->getOriginal('status'), ['issued', 'paid', 'void'], true) && array_diff(array_keys($invoice->getDirty()), self::FINAL_COLUMNS) !== []) {
                throw RecordLockedException::for($invoice);
            }
        });
        static::deleting(fn (self $invoice) => throw RecordLockedException::for($invoice));
    }

    protected function casts(): array
    {
        return ['project_id' => 'integer', 'source_id' => 'integer', 'total' => 'integer', 'version' => 'integer', 'issues' => 'array', 'contributors' => 'array', 'manual_items' => 'array', 'period_start' => 'date', 'period_end' => 'date', 'approved_at' => 'datetime', 'issued_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'invoice_id')->orderBy('id');
    }

    public function label(): string
    {
        return $this->number ?? 'DRAF-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** Semua yang membentuk isi invoice (juga yang barisnya sudah dicabut): tidak boleh mereview atau menyetujui. @return list<int> */
    public function shapers(): array
    {
        return array_values(array_unique(array_map('intval', array_filter([...($this->contributors ?? []), $this->created_by, $this->last_edited_by]))));
    }

    /** @return list<int> daftar kontributor ditambah pelaku */
    public function withContributor(int $userId): array
    {
        return array_values(array_unique([...($this->contributors ?? []), $userId]));
    }

    /** Ada karyawan yang harus ditagih manual dan belum dikonfirmasi. */
    public function awaitsManualEntry(): bool
    {
        return ($this->manual_items ?? []) !== [] && $this->manual_note === null;
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return match ($this->getAttribute('status')) {
            'draft', 'calculated', 'reviewed' => 'draft',
            'returned' => 'returned',
            'in_review' => 'in_review',
            'void' => 'cancelled',
            default => 'approved',
        };
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        return ['project' => [$this->project_id]];
    }
}
