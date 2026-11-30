<?php

namespace App\Modules\Benefit\Models;

use Illuminate\Database\Eloquent\Model;

class ProgramVersion extends Model
{
    protected $table = 'ben_program_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'employee_percent' => 'float', 'employee_fixed' => 'float', 'employer_percent' => 'float', 'employer_fixed' => 'float', 'basis_cap' => 'float', 'version' => 'integer'];
    }
}
