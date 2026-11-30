<?php

namespace App\Modules\Rbac\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Role = kumpulan kemampuan (bukan scope). Tidak ada hard delete: role dicabut (revoked_at). */
class Role extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['requires_mfa' => 'boolean', 'revoked_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RoleVersion::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(RoleVersion::class, 'current_version_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
