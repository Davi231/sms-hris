<?php

namespace App\Modules\Rbac\Models;

use App\Models\User;
use App\Support\Approval\Approvable;
use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penugasan role ke user dengan scope SENDIRI dan tanggal efektif.
 * Status: pending_approval | active | rejected | revoked.
 */
class RoleAssignment extends Model implements Approvable
{
    use HasEffectiveDating;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(AssignmentScope::class, 'assignment_id');
    }

    public function creatorId(): int
    {
        return (int) $this->granted_by;
    }

    public function status(): string
    {
        return match ($this->getAttribute('status')) {
            'pending_approval' => 'submitted',
            'active' => 'approved',
            'rejected' => 'rejected',
            default => 'cancelled',
        };
    }
}
