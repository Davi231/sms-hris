<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayInput extends Model
{
    protected $table = 'pay_inputs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_id' => 'integer', 'employee_id' => 'integer', 'data' => 'encrypted:array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
