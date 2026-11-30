<?php

namespace App\Modules\Organization\Models;

use App\Modules\Organization\Concerns\IsApprovableChange;
use App\Modules\Organization\OrgGraph;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrgPositionVersion extends Model implements Approvable, ScopedResource
{
    use IsApprovableChange;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'effective_from' => 'date', 'approved_at' => 'datetime', 'version' => 'integer', 'level' => 'integer'];
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(OrgPosition::class, 'position_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'unit_id');
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    public function scopeAttributes(): array
    {
        return ['unit' => app(OrgGraph::class)->scopeUnitIds($this->unit_id, null, $this->effective_from)];
    }
}
