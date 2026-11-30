<?php

namespace App\Modules\Training\Models;

use Illuminate\Database\Eloquent\Model;

/** Master pelatihan. Dinonaktifkan lewat status, tidak dihapus. */
class Course extends Model
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $table = 'trn_courses';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['valid_months' => 'integer', 'position_id' => 'integer'];
    }
}
