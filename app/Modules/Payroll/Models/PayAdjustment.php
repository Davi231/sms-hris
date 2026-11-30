<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayAdjustment extends Model
{
    protected $table = 'pay_adjustments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_id' => 'integer', 'employee_id' => 'integer', 'amount' => 'encrypted', 'taxable' => 'boolean', 'removed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
