<?php

namespace App\Modules\Organization\Models;

use App\Modules\Organization\Concerns\IsApprovableChange;
use App\Modules\Organization\OrgGraph;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrgUnitVersion extends Model implements Approvable, ScopedResource
{
    use IsApprovableChange;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'effective_from' => 'date', 'approved_at' => 'datetime', 'version' => 'integer'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'unit_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'parent_unit_id');
    }

    public function approvalVersion(): int
    {
        return $this->version;
    }

    /** Scope: unit itu dan induknya (pemandat induk menyetujui unit baru di bawahnya); leluhur ikut bila parameter menyalakannya (TODO-DEC-01). */
    public function scopeAttributes(): array
    {
        return ['unit' => app(OrgGraph::class)->scopeUnitIds($this->unit_id, $this->parent_unit_id, $this->effective_from)];
    }
}
