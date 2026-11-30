<?php

namespace App\Modules\Kpi\Models;

use Illuminate\Database\Eloquent\Model;

/** KPI-002: satu versi nilai target. Append-only. */
class KpiTarget extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['assessment_id' => 'integer', 'indicator_id' => 'integer', 'version' => 'integer', 'value' => 'float', 'effective_from' => 'date', 'created_by' => 'integer'];
    }
}
