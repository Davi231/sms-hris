<?php

namespace App\Modules\Site\Models;

use App\Models\User;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lokasi kerja. Dinonaktifkan lewat status (inactive), tidak pernah dihapus.
 * Scope bawaan hanya site dan wilayah. Scope proyek baru berlaku lewat salinan dari `SiteAccess::subject()` (default deny),
 * karena aturannya berbeda antara melihat dan mengubah.
 */
class Site extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    public const TIMEZONES = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'];

    protected $guarded = [];

    /** @var list<int> proyek yang boleh dipakai untuk pencocokan scope pada pemeriksaan ini */
    private array $accessProjects = [];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime', 'deactivated_at' => 'datetime'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function geofences(): HasMany
    {
        return $this->hasMany(SiteGeofence::class)->orderByDesc('version');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(SiteChange::class)->orderByDesc('id');
    }

    /** Tanggal hari ini menurut zona waktu site. */
    public function today(): string
    {
        return now($this->timezone)->toDateString();
    }

    public function timezoneLabel(): string
    {
        return self::TIMEZONES[$this->timezone] ?? $this->timezone;
    }

    /** @param list<int> $projectIds */
    public function withProjects(array $projectIds): static
    {
        $copy = clone $this;
        $copy->accessProjects = $projectIds;

        return $copy;
    }

    public function scopeAttributes(): array
    {
        return ['site' => [$this->id], 'region' => $this->region_id ? [$this->region_id] : [], 'project' => $this->accessProjects];
    }
}
