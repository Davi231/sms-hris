<?php

namespace App\Modules\Organization\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Master unit. Dinonaktifkan lewat versi bertanggal efektif (is_active=false), tidak pernah dihapus (aturan 9). */
class OrgUnit extends Model
{
    public const DEACTIVATION_COLUMN = 'is_active'; // pada versi (org_unit_versions.is_active)

    public const TYPES = ['department', 'service_group'];

    protected $guarded = [];

    public function versions(): HasMany
    {
        return $this->hasMany(OrgUnitVersion::class, 'unit_id')->orderByDesc('version');
    }
}
