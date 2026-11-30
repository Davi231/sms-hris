<?php

namespace App\Modules\Tax;

use App\Modules\Tax\Models\TaxProfile;
use App\Modules\Tax\Models\TaxResult;
use App\Modules\Tax\Models\TaxRule;

/**
 * TAX-003: menghitung pajak satu karyawan untuk satu periode memakai profil dan aturan yang efektif pada tanggal akhir periode. Profil atau
 * aturan tidak ada = "missing" (jangan menebak tarif, EX-TAX). Metode manual memakai angka yang diisi Tax. TODO-DEC-04.
 */
class TaxEngine
{
    public function calculate(int $periodId, int $employeeId, float $base, string $on, int $actorId): TaxResult
    {
        $profile = TaxProfile::query()->where('employee_id', $employeeId)->whereDate('effective_from', '<=', $on)->orderByDesc('effective_from')->orderByDesc('version')->first();
        $rule = TaxRule::query()->where('status', 'active')->whereDate('effective_from', '<=', $on)->orderByDesc('effective_from')->orderByDesc('version')->first();
        $row = TaxResult::query()->firstOrNew(['period_id' => $periodId, 'employee_id' => $employeeId]);
        $manual = $row->exists && $row->reason !== null && $row->rule_id === $rule?->id ? $row->amount : null;
        [$amount, $issue] = match (true) {
            $profile === null => [null, 'profile'],
            $rule === null => [null, 'rule'],
            $rule->method === 'flat_percent' => [(string) round($base * $rule->percent / 100, 2), null],
            default => [$manual, $manual === null ? 'manual' : null],
        };
        // Hasil yang sama dengan yang sudah direviu tidak kehilangan reviunya.
        $unchanged = $row->exists && $row->status === 'reviewed' && $row->amount === $amount && $row->base === (string) $base && $row->rule_id === $rule?->id;

        $row->fill(['rule_id' => $rule?->id, 'profile_version' => $profile?->version, 'base' => (string) $base, 'amount' => $amount, 'issue' => $issue,
            'reason' => $rule?->method === 'manual' ? $row->reason : null, 'status' => $unchanged ? 'reviewed' : ($amount === null ? 'missing' : 'calculated'), 'calculated_by' => $actorId]
            + ($unchanged ? [] : ['reviewed_by' => null, 'reviewed_at' => null]))->save();

        return $row;
    }

    public function allReviewed(int $periodId, array $employeeIds): bool
    {
        return TaxResult::query()->where('period_id', $periodId)->whereIn('employee_id', $employeeIds)->where('status', 'reviewed')->count() === count($employeeIds);
    }
}
