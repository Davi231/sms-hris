<?php

namespace App\Modules\Site\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Wilayah: acuan scope `region`. Dinonaktifkan (is_active), tidak dihapus. */
class Region extends Model
{
    public const DEACTIVATION_COLUMN = 'is_active';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
