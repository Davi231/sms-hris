<?php

namespace App\Modules\Organization\Concerns;

/**
 * Perubahan organisasi (versi unit/jabatan, tautan atasan) sebagai transaksi Approvable. Status tersimpan:
 * draft | in_review | returned | active | rejected | cancelled. Pembuat = pengubah terakhir (tidak ada self-approval).
 */
trait IsApprovableChange
{
    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status') === 'active' ? 'approved' : $this->getAttribute('status');
    }

    public function isOpen(): bool
    {
        return in_array($this->getAttribute('status'), ['draft', 'returned', 'in_review'], true);
    }
}
