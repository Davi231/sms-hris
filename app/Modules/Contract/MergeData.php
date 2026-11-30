<?php

namespace App\Modules\Contract;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\SensitiveData;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;

/**
 * CTR-002: nilai placeholder dari data karyawan dan penempatan. Dokumen resmi berbahasa Indonesia (TODO-DEC-06).
 * Gaji diisi per kontrak sampai struktur gaji PAY dipakai sebagai sumber (TODO-DEC-04).
 */
class MergeData
{
    public const KEYS = ['employee.name', 'employee.number', 'employee.nik', 'employee.address', 'employee.birth_place', 'employee.birth_date', 'position.name', 'project.name', 'site.name',
        'contract.number', 'contract.start_date', 'contract.end_date', 'salary.amount', 'company.name'];

    /** Placeholder yang memuat data sensitif => kunci field izin. */
    public const SENSITIVE = ['employee.nik' => 'employee.nik', 'salary.amount' => 'employee.salary'];

    public function __construct(private readonly PositionNames $positions, private readonly SensitiveData $sensitive) {}

    /** @return list<string> */
    public static function used(string $body): array
    {
        preg_match_all('/\{\{\s*([a-z_.]+)\s*\}\}/', $body, $found);

        return array_values(array_unique($found[1]));
    }

    public static function date(?Carbon $date): ?string
    {
        return $date?->copy()->locale('id')->isoFormat('D MMMM Y');
    }

    public function placement(Employee $employee, string $on): ?Assignment
    {
        return Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->whereDate('end_date', '>=', $on)->orderBy('start_date')->with(['project', 'site'])->first();
    }

    /** @return array<string, ?string> */
    public function values(Employee $employee, string $start, ?string $end, ?float $salary): array
    {
        $placement = $this->placement($employee, $start);
        $positionId = $placement?->position_id ?? $employee->currentEmployment(BusinessDate::now())?->position_id ?? $employee->employments()->reorder()->orderByDesc('version')->value('position_id');

        return [
            'employee.name' => $employee->full_name, 'employee.number' => $employee->employee_number,
            'employee.nik' => $employee->nik_enc ? $this->sensitive->decrypt($employee->nik_enc) : null,
            'employee.address' => $employee->address, 'employee.birth_place' => $employee->birth_place,
            'employee.birth_date' => self::date($employee->birth_date ? Carbon::parse($employee->birth_date) : null),
            'position.name' => $positionId ? $this->positions->for([$positionId])->get($positionId) : null,
            'project.name' => $placement?->project->name, 'site.name' => $placement?->site->name,
            'contract.start_date' => self::date(Carbon::parse($start)), 'contract.end_date' => $end ? self::date(Carbon::parse($end)) : null,
            'salary.amount' => $salary === null ? null : 'Rp '.number_format($salary, 0, ',', '.'), 'company.name' => 'PT Sadawira Multi Solusi',
        ];
    }

    /** Placeholder yang masih kosong tetap tertulis apa adanya agar terlihat. @param array<string, ?string> $values */
    public static function render(string $body, array $values): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', fn (array $m) => ($values[$m[1]] ?? '') !== '' ? $values[$m[1]] : '{{'.$m[1].'}}', $body);
    }

    /** @param array<string, ?string> $values @return list<string> variabel yang dipakai tetapi kosong (nomor diisi saat disetujui) */
    public static function missing(string $body, array $values): array
    {
        return array_values(array_filter(self::used($body), fn (string $key) => $key !== 'contract.number' && ($values[$key] ?? '') === ''));
    }
}
