<?php

namespace App\Modules\Kpi\Models;

use Illuminate\Database\Eloquent\Model;

/** Nilai manual atau ubah skor, dengan alasan. Append-only: baris terbaru per jenis yang berlaku. */
class KpiInput extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['actual', 'override'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['assessment_id' => 'integer', 'indicator_id' => 'integer', 'value' => 'float', 'created_by' => 'integer'];
    }
}
