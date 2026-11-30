<?php

namespace App\Modules\Assessment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ASM-001: rubrik penilaian. Dinonaktifkan lewat status. */
class AssessmentTemplate extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $table = 'asm_templates';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['current_version' => 'integer'];
    }

    public function criteria(?int $version = null): HasMany
    {
        return $this->hasMany(Criterion::class, 'template_id')->where('version', $version ?? $this->current_version)->orderBy('position');
    }
}
