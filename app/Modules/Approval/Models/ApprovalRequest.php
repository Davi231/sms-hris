<?php

namespace App\Modules\Approval\Models;

use App\Models\User;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengajuan approval. Sebagai Approvable: pembuat = pemohon; sebagai ScopedResource: atribut dari snapshot. */
class ApprovalRequest extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'workflow_snapshot' => 'array', 'scope_attributes' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime',
            'lock_version' => 'integer', 'current_position' => 'integer', 'subject_version' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class, 'request_id')->orderBy('id');
    }

    public function creatorId(): int
    {
        return (int) $this->requester_id;
    }

    public function status(): string
    {
        return $this->getAttribute('status');
    }

    public function scopeAttributes(): array
    {
        return $this->scope_attributes ?? [];
    }

    public function isOpen(): bool
    {
        return $this->getAttribute('status') === 'in_review';
    }

    /** @return list<array{position: int, slot: int, name: string, permission: string, fallback_permission: string}> */
    public function stepsAt(int $position): array
    {
        return array_values(array_filter($this->workflow_snapshot['steps'] ?? [], fn ($s) => $s['position'] === $position));
    }

    /** @return list<int> posisi berurutan pada snapshot */
    public function positions(): array
    {
        return array_values(array_unique(array_map(fn ($s) => $s['position'], $this->workflow_snapshot['steps'] ?? [])));
    }
}
