<?php

namespace App\Modules\Benefit;

use App\Modules\Benefit\Models\Enrollment;

/**
 * Kepesertaan efektif beserta parameter versinya (untuk snapshot payroll) dan perhitungan iuran. Rumus: persen x dasar (dibatasi plafon) +
 * nilai tetap, untuk pekerja dan pemberi kerja TERPISAH. TODO-DEC-04: aturan resmi belum diputuskan; tidak ada tarif bawaan.
 */
class BenefitCalculator
{
    /** @return list<array<string, mixed>> */
    public function snapshot(int $employeeId, string $date): array
    {
        return Enrollment::query()->where('employee_id', $employeeId)->where('status', 'active')->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))->with('program')->orderBy('program_id')->get()
            ->map(function (Enrollment $e) use ($date) {
                $v = $e->program->versionOn($date);

                return ['program_id' => $e->program_id, 'code' => $e->program->code, 'name' => $e->program->name, 'member_number' => $e->member_number, 'version' => $v?->version, 'basis' => $v?->basis,
                    'employee_percent' => $v?->employee_percent, 'employee_fixed' => $v?->employee_fixed, 'employer_percent' => $v?->employer_percent, 'employer_fixed' => $v?->employer_fixed, 'cap' => $v?->basis_cap];
            })->values()->all();
    }

    /** @param array<string, mixed> $row @return array{employee: float, employer: float} */
    public static function amounts(array $row, float $basic, float $gross): array
    {
        $base = $row['basis'] === 'gross' ? $gross : $basic;
        $base = $row['cap'] !== null ? min($base, (float) $row['cap']) : $base;

        return ['employee' => round($base * (float) $row['employee_percent'] / 100 + (float) $row['employee_fixed'], 2), 'employer' => round($base * (float) $row['employer_percent'] / 100 + (float) $row['employer_fixed'], 2)];
    }
}
