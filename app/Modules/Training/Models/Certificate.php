<?php

namespace App\Modules\Training\Models;

use App\Modules\Employee\Models\Employee;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sertifikat. Perpanjangan membuat baris baru; yang lama tetap tersimpan (UAT-TRN). */
class Certificate extends Model
{
    protected $table = 'trn_certificates';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'course_id' => 'integer', 'issued_on' => 'date', 'expires_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Hanya sertifikat terbaru per karyawan dan pelatihan (belum digantikan). */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNotExists(fn ($q) => $q->from('trn_certificates as newer')->whereColumn('newer.previous_id', 'trn_certificates.id'));
    }

    /** valid | expiring | expired */
    public function validity(int $warningDays): string
    {
        if ($this->expires_on === null) {
            return 'valid';
        }

        $date = $this->expires_on->toDateString();

        return match (true) {
            $date < BusinessDate::today() => 'expired',
            $date <= BusinessDate::now()->addDays($warningDays)->toDateString() => 'expiring',
            default => 'valid',
        };
    }
}
