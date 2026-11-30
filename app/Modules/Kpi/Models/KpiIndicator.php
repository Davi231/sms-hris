<?php

namespace App\Modules\Kpi\Models;

use App\Modules\Form\Models\FormTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KPI-001: satu indikator pada satu versi template. */
class KpiIndicator extends Model
{
    /** Arah target. */
    public const DIRECTIONS = ['higher', 'lower'];

    /** Sumber nilai aktual (keputusan pemilik proyek 2026-11-29, TODO-DEC-03). */
    public const SOURCES = ['manual', 'report_count', 'report_sum', 'report_avg', 'attendance_rate', 'ontime_rate'];

    public const REPORT_SOURCES = ['report_count', 'report_sum', 'report_avg'];

    /** Sumber yang butuh field angka pada formulir laporan. */
    public const FIELD_SOURCES = ['report_sum', 'report_avg'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version_id' => 'integer', 'weight' => 'float', 'form_template_id' => 'integer', 'position' => 'integer'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(KpiTemplateVersion::class, 'version_id');
    }

    public function formTemplate(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }
}
