<?php

namespace App\Modules\Payroll;

use App\Modules\Payroll\Models\PayResult;

/** Isi slip (dokumen resmi berbahasa Indonesia, TODO-DEC-06) dari hasil yang tersimpan. */
final class PayslipText
{
    public static function make(PayResult $result): string
    {
        $rupiah = fn (float $n) => 'Rp '.number_format($n, 0, ',', '.');
        $period = $result->period;
        $lines = ['PT SADAWIRA MULTI SOLUSI', 'SLIP GAJI '.$period->code, 'Periode '.$period->period_start->format('d-m-Y').' s.d. '.$period->period_end->format('d-m-Y'),
            $result->employee->employee_number.' - '.$result->employee->full_name, ''];

        foreach (['earning' => 'PENDAPATAN', 'deduction' => 'POTONGAN', 'employer' => 'DIBAYAR PEMBERI KERJA (tidak mengurangi gaji)'] as $kind => $title) {
            $rows = array_filter($result->lines, fn ($l) => $l['kind'] === $kind);

            if ($rows === []) {
                continue;
            }

            $lines[] = $title;

            foreach ($rows as $row) {
                $lines[] = '  '.str_pad(mb_substr($row['name'], 0, 40), 42).$rupiah($row['amount']);
            }

            $lines[] = '';
        }

        return implode("\n", [...$lines, 'Total pendapatan : '.$rupiah((float) $result->gross), 'Total potongan   : '.$rupiah((float) $result->deductions), 'DITERIMA         : '.$rupiah((float) $result->net)]);
    }
}
