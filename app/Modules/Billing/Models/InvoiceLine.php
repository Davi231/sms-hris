<?php

namespace App\Modules\Billing\Models;

use App\Support\Concerns\RecordLockedException;
use Illuminate\Database\Eloquent\Model;

/** Baris invoice menyimpan salinan tarif; hanya dapat berubah selama invoice masih dapat diubah (UAT-BIL). */
class InvoiceLine extends Model
{
    protected $table = 'bil_lines';

    protected $guarded = [];

    protected static function booted(): void
    {
        $guard = function (self $line) {
            if (! Invoice::query()->whereKey($line->invoice_id)->whereIn('status', Invoice::EDITABLE)->exists()) {
                throw RecordLockedException::for($line);
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    protected function casts(): array
    {
        return ['invoice_id' => 'integer', 'quantity' => 'integer', 'rate' => 'integer', 'amount' => 'integer'];
    }
}
