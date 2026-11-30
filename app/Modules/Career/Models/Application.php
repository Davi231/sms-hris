<?php

namespace App\Modules\Career\Models;

use App\Models\User;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** CAR-003: satu lamaran. Pemiliknya pelamar; Recruitment menjangkaunya lewat scope lowongan. Tidak pernah dihapus. */
class Application extends Model implements ScopedResource
{
    /** Status publik (nama tahap internal ATS tidak ditampilkan). */
    public const STATUSES = ['submitted', 'in_process', 'completed', 'withdrawn'];

    public const WITHDRAWABLE = ['submitted', 'in_process'];

    protected $table = 'car_applications';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['vacancy_id' => 'integer', 'user_id' => 'integer', 'consent_version' => 'integer', 'snapshot' => 'array', 'submitted_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->active_key = $row->getAttribute('status') === 'withdrawn' ? null : $row->vacancy_id.':'.$row->user_id;
        });
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeAttributes(): array
    {
        return ['owner_user_id' => $this->user_id] + $this->vacancy->scopeAttributes();
    }
}
