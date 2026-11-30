<?php

namespace App\Support\Concerns;

use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Versi berlaku per tanggal (PRD aturan 3): shift, lokasi, struktur gaji,
 * kebijakan, atasan. Kolom `effective_from` (date) dan `effective_to` (date,
 * nullable; null = masih berlaku). Kedua ujung inklusif.
 *
 * Tanggal yang dipakai adalah tanggal lokal site (aturan waktu): pemanggil yang
 * menentukan, bukan trait ini.
 */
trait HasEffectiveDating
{
    /** @param Builder<static> $query */
    public function scopeEffectiveOn(Builder $query, CarbonInterface|string $date): void
    {
        $day = Carbon::parse($date)->toDateString();

        // whereDate: tetap benar bila kolom tersimpan dengan komponen waktu (mis. cast date di SQLite).
        $query->whereDate($this->qualifyColumn('effective_from'), '<=', $day)
            ->where(function (Builder $q) use ($day) {
                $q->whereNull($this->qualifyColumn('effective_to'))
                    ->orWhereDate($this->qualifyColumn('effective_to'), '>=', $day);
            });
    }

    /** @param Builder<static> $query */
    public function scopeEffectiveNow(Builder $query): void
    {
        $this->scopeEffectiveOn($query, BusinessDate::now());
    }

    public function isEffectiveOn(CarbonInterface|string $date): bool
    {
        $day = Carbon::parse($date)->toDateString();
        $from = Carbon::parse($this->getRawOriginal('effective_from') ?? $this->getAttribute('effective_from'))->toDateString();
        $to = $this->getAttribute('effective_to');

        return $from <= $day && ($to === null || Carbon::parse($to)->toDateString() >= $day);
    }
}
