<?php

namespace App\Modules\Onboarding\Models;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proses onboarding satu karyawan. Scope: unit pada hubungan kerja terbaru (termasuk yang belum mulai). */
class OnboardingCase extends Model implements ScopedResource
{
    public const STATUSES = ['draft', 'checklist', 'verified', 'ready', 'active', 'cancelled'];

    public const EDITABLE = ['draft', 'checklist'];

    protected $table = 'onb_cases';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'application_id' => 'integer', 'pic_user_id' => 'integer', 'start_date' => 'date', 'verified_at' => 'datetime', 'activated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->active_key = $row->getAttribute('status') === 'cancelled' ? null : (string) $row->employee_id;
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OnboardingItem::class, 'case_id')->orderBy('id');
    }

    public function scopeAttributes(): array
    {
        $unit = $this->employee->employments()->reorder()->orderByDesc('version')->value('unit_id');

        return ['unit' => $unit ? [(int) $unit] : []];
    }
}
