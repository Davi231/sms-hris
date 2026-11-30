<?php

namespace App\Modules\Payroll;

use App\Modules\Benefit\BenefitCalculator;
use App\Modules\Config\Parameters;
use App\Modules\Payroll\Models\PayAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Tax\TaxEngine;
use Illuminate\Support\Collection;

/**
 * KERANGKA perhitungan (versi `pay-1`), TODO-DEC-04. Gross = jumlah pendapatan; take-home = gross - potongan pekerja; iuran pemberi kerja
 * disimpan terpisah (H.2). Prorata, THR, pembulatan resmi, dan potongan absensi/cuti BELUM diputuskan: tidak dihitung, hanya dicatat sebagai
 * peringatan. Lembur dihitung hanya bila tarif per jam diisi (`pay.overtime_hourly_rate`) atau diganti komponen koreksi kode OVERTIME;
 * selain itu karyawan diblokir. Pajak tanpa profil/aturan juga memblokir (`pay.require_tax`).
 */
class PayrollCalculator
{
    public const VERSION = 'pay-1';

    public function __construct(private readonly TaxEngine $tax, private readonly Parameters $parameters) {}

    /**
     * @param  array<string, mixed>  $input  snapshot cut-off (kosong untuk periode adjustment)
     * @param  Collection<int, PayAdjustment>  $adjustments
     * @return array{status: string, gross: float, deductions: float, net: float, employer: float, lines: list<array<string, mixed>>, issues: list<array{key: string, blocking: bool}>}
     */
    public function calculate(PayrollPeriod $period, int $employeeId, array $input, Collection $adjustments, int $actorId): array
    {
        // Data hilang ditandai belum tersedia, bukan dihitung dari nol.
        if ($input['missing_salary'] ?? false) {
            return ['status' => 'blocked', 'gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0, 'employer' => 0.0, 'lines' => [], 'issues' => [['key' => 'no_salary', 'blocking' => true]]];
        }

        $on = $period->period_end;
        $lines = [];
        $issues = [];
        $add = function (string $code, string $name, string $kind, float $amount, bool $taxable, string $source) use (&$lines) {
            $lines[] = compact('code', 'name', 'kind', 'amount', 'taxable', 'source');
        };

        foreach ($input['components'] ?? [] as $c) {
            $add($c['code'], $c['name'], $c['kind'], (float) $c['amount'], (bool) $c['taxable'], $c['category']);
        }

        foreach ($adjustments as $a) {
            $add($a->code, $a->name, $a->kind, (float) $a->amount, $a->taxable, 'adjustment');
        }

        $minutes = $input['overtime_minutes'] ?? 0;

        if ($minutes > 0) {
            $rate = $this->parameters->get('pay.overtime_hourly_rate', $on); // TODO-DEC-04

            if ($rate !== null) {
                $add('OVERTIME', 'Lembur', 'earning', round($minutes / 60 * $rate, 2), true, 'overtime');
            } elseif (! $adjustments->contains('code', 'OVERTIME')) {
                $issues[] = ['key' => 'overtime_rate', 'blocking' => true];
            }
        }

        if (($input['attendance']['pending'] ?? 0) > 0) {
            $issues[] = ['key' => 'attendance_pending', 'blocking' => true];
        }

        foreach (['unpaid_leave' => ($input['unpaid_leave_days'] ?? 0) > 0, 'absence' => ($input['attendance']['absent'] ?? 0) > 0, 'proration' => $input['joined_in_period'] ?? false, 'left_in_period' => ($input['left_on'] ?? null) !== null] as $key => $flag) {
            if ($flag) {
                $issues[] = ['key' => $key, 'blocking' => false];
            }
        }

        $sum = function (string $kind, ?callable $filter = null) use (&$lines): float {
            return (float) array_sum(array_map(fn (array $l) => $l['kind'] === $kind && ($filter === null || $filter($l)) ? $l['amount'] : 0, $lines));
        };
        $gross = $sum('earning');
        $basic = $sum('earning', fn ($l) => $l['source'] === 'basic');
        $employer = 0.0;

        foreach ($input['benefits'] ?? [] as $benefit) {
            if ($benefit['version'] === null) {
                $issues[] = ['key' => 'benefit_rule', 'blocking' => true];

                continue;
            }

            $amounts = BenefitCalculator::amounts($benefit, $basic, $gross);
            $add('BEN-'.$benefit['code'], $benefit['name'], 'deduction', $amounts['employee'], false, 'benefit');
            $add('BEN-'.$benefit['code'], $benefit['name'], 'employer', $amounts['employer'], false, 'benefit');
            $employer += $amounts['employer'];
        }

        // Periode koreksi: pajak hanya bila ada komponen kena pajak.
        $taxable = $sum('earning', fn ($l) => $l['taxable']);

        if ($this->parameters->get('pay.require_tax', $on) && ($period->type === 'regular' || $taxable > 0)) { // TODO-DEC-04
            $result = $this->tax->calculate($period->id, $employeeId, $taxable, $on->toDateString(), $actorId);

            if ($result->amount === null) {
                $issues[] = ['key' => 'tax_'.$result->issue, 'blocking' => true];
            } else {
                $add('TAX', 'Pajak', 'deduction', (float) $result->amount, false, 'tax');
            }
        }

        $deductions = $sum('deduction');
        $net = $gross - $deductions;

        if ($net < 0) {
            $issues[] = ['key' => 'negative_net', 'blocking' => true];
        }

        return ['status' => collect($issues)->contains('blocking', true) ? 'blocked' : 'ok', 'gross' => round($gross, 2), 'deductions' => round($deductions, 2), 'net' => round($net, 2),
            'employer' => round($employer, 2), 'lines' => $lines, 'issues' => $issues];
    }
}
