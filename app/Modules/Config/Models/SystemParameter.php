<?php

namespace App\Modules\Config\Models;

use App\Support\Approval\Approvable;
use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;

/**
 * Parameter sistem berversi dan bertanggal efektif (CLAUDE.md: bukan hardcode).
 * Status tersimpan: draft | validated | approved. Effective/Retired diturunkan (ParameterStates); baris tidak pernah dihapus.
 * Sebagai Approvable: pembuat = pengubah terakhir (pemisahan tugas untuk parameter kritis).
 */
class SystemParameter extends Model implements Approvable
{
    use HasEffectiveDating;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'json', 'version' => 'integer', 'effective_from' => 'date', 'effective_to' => 'date',
            'validated_at' => 'datetime', 'approved_at' => 'datetime', 'source_version' => 'integer',
        ];
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return match ($this->getAttribute('status')) {
            'validated' => 'submitted',
            'approved' => 'approved',
            default => 'draft',
        };
    }
}
