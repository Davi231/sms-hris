<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Employee\Models\Employee;
use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayResult extends Model
{
    protected $table = 'pay_results';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_id' => 'integer', 'employee_id' => 'integer', 'gross' => 'encrypted', 'deductions' => 'encrypted', 'net' => 'encrypted', 'employer' => 'encrypted', 'lines' => 'encrypted:array', 'issues' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Hasil periode yang sudah disetujui tidak berubah (BR-PAY). */
    protected static function booted(): void
    {
        $guard = function (self $row) {
            if (PayrollPeriod::query()->whereKey($row->period_id)->whereIn('status', PayrollPeriod::FINAL)->exists()) {
                throw RecordLockedException::for($row);
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'period_id');
    }
}
