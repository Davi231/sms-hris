<?php

namespace App\Modules\Employee\Models;

use App\Modules\Employee\SensitiveData;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perubahan profil. Sensitif (identity, bank) = Approvable lewat APR; kind `profile` = perubahan langsung yang hanya dicatat (status applied).
 * Status tersimpan: draft | in_review | returned | approved | rejected | cancelled | applied. Pembuat = pengubah terakhir (tidak ada self-approval).
 */
class EmployeeChange extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected $hidden = ['payload_enc'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'summary' => 'array', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status');
    }

    public function isOpen(): bool
    {
        return in_array($this->getAttribute('status'), ['draft', 'returned', 'in_review'], true);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->payload_enc ? json_decode(app(SensitiveData::class)->decrypt($this->payload_enc), true) : [];
    }

    public function scopeAttributes(): array
    {
        return $this->employee->scopeAttributes();
    }
}
