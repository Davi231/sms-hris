<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Career\Models\Application;
use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proses seleksi satu lamaran. */
class Candidacy extends Model
{
    protected $table = 'ats_candidacies';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['application_id' => 'integer', 'vacancy_id' => 'integer', 'stage_id' => 'integer', 'hired_employee_id' => 'integer', 'hired_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hired_employee_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CandidacyEvent::class, 'candidacy_id')->orderByDesc('id');
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class, 'candidacy_id')->orderBy('scheduled_at');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'candidacy_id')->orderByDesc('id');
    }
}
