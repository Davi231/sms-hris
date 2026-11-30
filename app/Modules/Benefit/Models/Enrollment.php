<?php

namespace App\Modules\Benefit\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    protected $table = 'ben_enrollments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'program_id' => 'integer', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(BenefitProgram::class, 'program_id');
    }
}
