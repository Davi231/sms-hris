<?php

namespace App\Modules\Employee\Models;

use App\Models\User;
use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Employee\EmployeeIntegrations;
use App\Support\Scope\ScopedResource;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu ID employee per orang. Dinonaktifkan lewat status `inactive`, tidak pernah dihapus (aturan 2 dan 9). Scope dari unit employment aktif, akun yang ditautkan, dan penempatan berjalan (ASN). */
class Employee extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected $hidden = ['nik_enc', 'nik_hash'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'join_date' => 'date', 'activated_at' => 'datetime', 'deactivated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employments(): HasMany
    {
        return $this->hasMany(EmployeeEmployment::class)->orderByDesc('effective_from')->orderByDesc('version');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(EmployeeBankAccount::class)->orderByDesc('effective_from')->orderByDesc('version');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(EmployeeChange::class)->latest('id');
    }

    public function currentEmployment(?CarbonInterface $on = null): ?EmployeeEmployment
    {
        return app(EmployeeEmploymentReader::class)->on($this, $on ?? BusinessDate::now());
    }

    /** unit = unit employment yang berlaku (scope unit); owner/subject = akun yang ditautkan (own/subordinates); project/site/region = penempatan hari ini. */
    public function scopeAttributes(): array
    {
        $unit = $this->currentEmployment()?->unit_id ?? $this->employments->last()?->unit_id;

        return array_filter(['unit' => $unit ? [$unit] : null, 'owner_user_id' => $this->user_id, 'subject_user_id' => $this->user_id], fn ($v) => $v !== null)
            + app(EmployeeIntegrations::class)->scopeAttributes($this->id);
    }
}
