<?php

namespace App\Modules\Project\Models;

use Illuminate\Database\Eloquent\Model;

/** Master jenis layanan: dinonaktifkan lewat `is_active`, tidak dihapus. */
class ServiceType extends Model
{
    public const DEACTIVATION_COLUMN = 'is_active';

    public const GROUPS = ['facility', 'security', 'support', 'agency'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
