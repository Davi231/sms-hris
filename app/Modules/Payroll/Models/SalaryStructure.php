<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryStructure extends Model
{
    protected $table = 'pay_salaries';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'version' => 'integer', 'effective_from' => 'date', 'components' => 'encrypted:array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
