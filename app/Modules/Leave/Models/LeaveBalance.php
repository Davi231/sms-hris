<?php

namespace App\Modules\Leave\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Saldo satu karyawan, satu jenis, satu periode. Angkanya hidup di buku mutasi. */
class LeaveBalance extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'leave_type_id' => 'integer', 'period_start' => 'date', 'period_end' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LeaveBalanceEntry::class, 'balance_id')->orderBy('id');
    }
}
