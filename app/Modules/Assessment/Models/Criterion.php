<?php

namespace App\Modules\Assessment\Models;

use Illuminate\Database\Eloquent\Model;

class Criterion extends Model
{
    protected $table = 'asm_criteria';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'version' => 'integer', 'weight' => 'float', 'max_score' => 'integer'];
    }
}
