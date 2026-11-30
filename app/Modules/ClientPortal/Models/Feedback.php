<?php

namespace App\Modules\ClientPortal\Models;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** CPT-004: evaluasi layanan dari PIC klien. Tidak dihapus. */
class Feedback extends Model implements ScopedResource
{
    protected $table = 'cpt_feedback';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['project_id' => 'integer', 'site_id' => 'integer', 'rating' => 'integer', 'responded_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeAttributes(): array
    {
        return ['project' => [$this->project_id], 'site' => $this->site_id ? [$this->site_id] : []];
    }
}
