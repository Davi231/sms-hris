<?php

namespace App\Modules\Rbac\Models;

use App\Models\User;
use App\Support\Approval\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Versi hak sebuah role: draft -> reviewed (oleh orang lain) -> active -> superseded. */
class RoleVersion extends Model implements Approvable
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'reviewed_at' => 'datetime', 'activated_at' => 'datetime'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RoleVersionPermission::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(RoleVersionField::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return $this->permissions->pluck('permission_key')->all();
    }

    public function creatorId(): int
    {
        // Orang yang terakhir mengubah versi ini; dia tidak boleh mereviunya (maker-checker).
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    /** Pemetaan ke status approval bersama. */
    public function status(): string
    {
        return match ($this->getAttribute('status')) {
            'draft' => 'submitted', // draf yang diajukan menunggu reviu
            'reviewed', 'active' => 'approved',
            default => 'cancelled',
        };
    }
}
