<?php

namespace App\Modules\Approval\Models;

use App\Support\Approval\Approvable;
use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Definisi workflow berversi. Tidak dihapus (aturan 9): versi lama berstatus retired.
 * Implement Approvable agar aktivasi mengikuti maker-checker (pengaktif != pengubah terakhir).
 */
class ApprovalWorkflow extends Model implements Approvable
{
    use HasEffectiveDating;

    /** Dinonaktifkan lewat status, bukan dihapus (guard master). */
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['separation_of_duties' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date', 'activated_at' => 'datetime', 'version' => 'integer'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalWorkflowStep::class, 'workflow_id')->orderBy('position')->orderBy('slot');
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return match ($this->getAttribute('status')) {
            'draft' => 'submitted',
            'active' => 'approved',
            default => 'cancelled',
        };
    }

    /** @return array{workflow: array<string, mixed>, steps: list<array<string, mixed>>} */
    public function snapshot(): array
    {
        return [
            'workflow' => [
                'id' => $this->id, 'name' => $this->name, 'version' => $this->version, 'transaction_type' => $this->transaction_type,
                'scope' => $this->scope_key, 'separation_of_duties' => $this->separation_of_duties,
            ],
            'steps' => $this->steps->map(fn ($s) => [
                'position' => (int) $s->position, 'slot' => (int) $s->slot, 'name' => $s->name, 'permission' => $s->permission, 'fallback_permission' => $s->fallback_permission,
            ])->all(),
        ];
    }
}
