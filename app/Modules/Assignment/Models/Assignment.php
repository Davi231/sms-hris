<?php

namespace App\Modules\Assignment\Models;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penempatan employee pada proyek, site, dan jabatan untuk suatu periode. Proyek, site, dan jabatan tidak diubah: pindah = mutasi (baris baru).
 * Status dihitung dari tanggal lokal site; hanya pembatalan yang disimpan. Tidak pernah dihapus.
 * Scope bawaan: proyek, site, wilayah site. Scope unit hanya lewat `AssignmentAccess::subject()` untuk melihat (default deny).
 */
class Assignment extends Model implements ScopedResource
{
    public const LOCATION_MODES = ['site', 'mobile'];

    public const STATUSES = ['planned', 'active', 'ended', 'cancelled'];

    protected $guarded = [];

    private ?int $accessUnit = null;

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'position_id' => 'integer', 'supervisor_user_id' => 'integer', 'previous_assignment_id' => 'integer',
            'start_date' => 'date', 'end_date' => 'date', 'previous_end_date' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_assignment_id');
    }

    public function successors(): HasMany
    {
        return $this->hasMany(self::class, 'previous_assignment_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AssignmentChange::class)->orderByDesc('id');
    }

    /** @param string|null $day tanggal lokal site; null = hari ini di zona site */
    public function statusOn(?string $day = null): string
    {
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }

        $day ??= $this->site->today();

        return match (true) {
            $this->start_date->toDateString() > $day => 'planned',
            $this->end_date->toDateString() < $day => 'ended',
            default => 'active',
        };
    }

    /** Tidak dibatalkan dan periodenya mencakup tanggal itu (ASN-004). */
    public function scopeCovering(Builder $query, string $day): void
    {
        $query->whereNull('assignments.cancelled_at')->whereDate('assignments.start_date', '<=', $day)->whereDate('assignments.end_date', '>=', $day);
    }

    /** "Hari ini" mengikuti zona masing-masing site. $status: planned | active | ended | cancelled | open (planned atau active). */
    public function scopeWithStatus(Builder $query, string $status): void
    {
        if ($status === 'cancelled') {
            $query->whereNotNull('assignments.cancelled_at');

            return;
        }

        $query->whereNull('assignments.cancelled_at')->where(function (Builder $any) use ($status) {
            foreach (array_keys(Site::TIMEZONES) as $timezone) {
                $today = now($timezone)->toDateString();

                $any->orWhere(function (Builder $q) use ($timezone, $today, $status) {
                    $q->whereIn('assignments.site_id', Site::query()->where('timezone', $timezone)->select('id'));

                    match ($status) {
                        'planned' => $q->whereDate('assignments.start_date', '>', $today),
                        'active' => $q->whereDate('assignments.start_date', '<=', $today)->whereDate('assignments.end_date', '>=', $today),
                        'ended' => $q->whereDate('assignments.end_date', '<', $today),
                        'open' => $q->whereDate('assignments.end_date', '>=', $today),
                        default => $q->whereRaw('1 = 0'),
                    };
                });
            }
        });
    }

    public function withUnit(?int $unitId): static
    {
        $copy = clone $this;
        $copy->accessUnit = $unitId;

        return $copy;
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;

        return ['project' => $this->project_id ? [$this->project_id] : [], 'site' => $this->site_id ? [$this->site_id] : [],
            'region' => $region ? [$region] : [], 'unit' => $this->accessUnit ? [$this->accessUnit] : []];
    }
}
