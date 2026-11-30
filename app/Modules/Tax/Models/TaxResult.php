<?php

namespace App\Modules\Tax\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxResult extends Model
{
    protected $table = 'tax_results';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_id' => 'integer', 'employee_id' => 'integer', 'base' => 'encrypted', 'amount' => 'encrypted', 'calculated_by' => 'integer', 'reviewed_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(TaxRule::class, 'rule_id');
    }
}
