<?php

namespace App\Modules\Organization\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Master jabatan (kode unik). Dinonaktifkan lewat versi bertanggal efektif, tidak pernah dihapus. */
class OrgPosition extends Model
{
    public const DEACTIVATION_COLUMN = 'is_active'; // pada versi (org_position_versions.is_active)

    protected $guarded = [];

    public function versions(): HasMany
    {
        return $this->hasMany(OrgPositionVersion::class, 'position_id')->orderByDesc('version');
    }
}
