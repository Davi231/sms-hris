<?php

namespace App\Modules\Contract\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** CTR-001: template kontrak; dinonaktifkan lewat status. */
class ContractTemplate extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    public const TYPES = ['pkwt', 'pkwtt', 'other'];

    protected $table = 'ctr_templates';

    protected $guarded = [];

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class, 'template_id')->orderByDesc('version');
    }

    public function approvedVersion(): ?TemplateVersion
    {
        return $this->versions()->where('status', 'approved')->first();
    }
}
