<?php

namespace App\Modules\Benefit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BenefitProgram extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $table = 'ben_programs';

    protected $guarded = [];

    public function versions(): HasMany
    {
        return $this->hasMany(ProgramVersion::class, 'program_id')->orderByDesc('effective_from')->orderByDesc('version');
    }

    public function versionOn(string $date): ?ProgramVersion
    {
        return $this->versions()->whereDate('effective_from', '<=', $date)->first();
    }
}
