<?php

namespace App\Modules\Kpi\Models;

use App\Support\Concerns\Lockable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KPI-004: salinan hasil satu revisi. Terkunci setelah diputuskan (locked_at); koreksi selalu revisi baru. */
class KpiResult extends Model
{
    use Lockable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['assessment_id' => 'integer', 'revision' => 'integer', 'lines' => 'array', 'parameters' => 'array', 'total' => 'float', 'calculated_at' => 'datetime',
            'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(KpiAssessment::class, 'assessment_id');
    }
}
