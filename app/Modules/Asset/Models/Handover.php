<?php

namespace App\Modules\Asset\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Serah terima. Riwayat tidak dihapus; "outstanding" = belum ada hasil pengembalian. */
class Handover extends Model
{
    protected $table = 'ast_handovers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['asset_id' => 'integer', 'employee_id' => 'integer', 'quantity' => 'integer', 'assigned_on' => 'date', 'returned_on' => 'date', 'incident_report' => 'encrypted'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function scopeOutstanding(Builder $query): void
    {
        $query->whereNull('outcome');
    }
}
