<?php

namespace App\Modules\Tax\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    public const METHODS = ['manual', 'flat_percent'];

    protected $table = 'tax_rules';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'percent' => 'float', 'effective_from' => 'date', 'created_by' => 'integer'];
    }
}
