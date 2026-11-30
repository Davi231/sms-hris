<?php

namespace App\Modules\Tax\Models;

use Illuminate\Database\Eloquent\Model;

class TaxProfile extends Model
{
    protected $table = 'tax_profiles';

    protected $guarded = [];

    protected $hidden = ['tax_number_enc'];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'version' => 'integer', 'effective_from' => 'date'];
    }
}
