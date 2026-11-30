<?php

namespace App\Modules\Project\Models;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Proyek. Dinonaktifkan lewat status (Closed), tidak pernah dihapus. Sebagai Approvable: pembuat = pengubah terakhir (aktivasi butuh orang kedua).
 * Scope: proyek itu sendiri (project) untuk penugasan scope proyek.
 */
class Project extends Model implements Approvable, ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    /** Status yang menghitung sebagai proyek berjalan (menghalangi penutupan klien). */
    public const RUNNING = ['active', 'closing'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'approved_at' => 'datetime', 'activated_at' => 'datetime', 'closing_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function sites(): HasMany
    {
        return $this->hasMany(ProjectSite::class);
    }

    public function quotas(): HasMany
    {
        return $this->hasMany(ProjectQuota::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ProjectChange::class)->orderByDesc('id');
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status') === 'active' ? 'approved' : $this->getAttribute('status');
    }

    public function scopeAttributes(): array
    {
        return ['project' => [$this->id]];
    }
}
