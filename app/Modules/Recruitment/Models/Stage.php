<?php

namespace App\Modules\Recruitment\Models;

use Illuminate\Database\Eloquent\Model;

/** ATS-003: tahap seleksi yang dapat dikonfigurasi per jenis layanan. */
class Stage extends Model
{
    protected $table = 'ats_stages';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['service_type_id' => 'integer', 'position' => 'integer', 'is_active' => 'boolean'];
    }
}
