<?php

namespace App\Modules\Employee\Models;

use App\Modules\Employee\SensitiveData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rekening yang SUDAH disetujui (bertanggal efektif). Baris tidak diubah setelah dibuat; rekening baru = versi baru. */
class EmployeeBankAccount extends Model
{
    protected $guarded = [];

    protected $hidden = ['account_number_enc'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'version' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Nomor lengkap: hanya untuk pemakai yang berwenang (payroll/pembayaran, atau pembukaan yang diaudit). */
    public function accountNumber(): string
    {
        return app(SensitiveData::class)->decrypt($this->account_number_enc);
    }
}
