<?php

namespace App\Modules\Billing;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\PositionNames;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Rate;
use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Collection;

/**
 * BIL-002: kuantitas jasa dari data tervalidasi, hanya untuk periode yang sudah berakhir. person_month = karyawan unik yang ditempatkan
 * pada periode (TANPA prorata, belum diputuskan); yang pindah proyek, jabatan, atau site pada periode itu TIDAK ditagih otomatis dan
 * harus diisi manual. person_day = catatan absensi hadir yang tidak ditolak dan tidak menunggu review. Tanpa tarif atau dengan absensi
 * yang belum diputuskan, perhitungan diblokir: tidak ada angka tebakan. Pajak tidak dihitung. TODO-DEC-09
 */
class BillingCalculator
{
    public const FORMULA = 'bil-1';

    public function __construct(private readonly PositionNames $positions) {}

    /** @return array{lines: list<array<string, mixed>>, issues: list<string>, manual: list<string>} manual = nomor karyawan yang harus ditagih manual */
    public function calculate(Invoice $invoice): array
    {
        [$from, $to] = [$invoice->period_start->toDateString(), $invoice->period_end->toDateString()];

        if ($to >= BusinessDate::today()) {
            return ['lines' => [], 'issues' => [__('bil::bil.issue.period_open')], 'manual' => []];
        }

        $placements = Assignment::query()->where('project_id', $invoice->project_id)->whereNull('cancelled_at')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get(['id', 'employee_id', 'position_id', 'site_id']);

        if ($placements->isEmpty()) {
            return ['lines' => [], 'issues' => [__('bil::bil.issue.no_placement')], 'manual' => []];
        }

        $records = AttendanceRecord::query()->where('project_id', $invoice->project_id)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->where('state', '!=', 'rejected')->get(['assignment_id', 'site_id', 'clock_in_at', 'needs_review']);
        $positionOf = $placements->pluck('position_id', 'id');
        $names = $this->positions->for($placements->pluck('position_id')->unique()->all());
        $sites = Site::query()->whereIn('id', $placements->pluck('site_id'))->pluck('name', 'id');
        $rates = Rate::query()->where('project_id', $invoice->project_id)->whereDate('effective_from', '<=', $from)->orderBy('effective_from')->orderBy('id')->get();
        $lines = [];
        $issues = [];
        $moved = $this->moved($placements->pluck('employee_id')->unique()->all(), $from, $to);
        $manual = collect();

        foreach ($placements->groupBy(fn (Assignment $a) => $a->position_id.':'.$a->site_id) as $group) {
            [$position, $site] = [(int) $group->first()->position_id, (int) $group->first()->site_id];
            $rate = $this->rate($rates, $position);

            if ($rate === null) {
                $issues[] = __('bil::bil.issue.no_rate', ['position' => $names->get($position), 'date' => $from]);

                continue;
            }

            if ($rate->unit === 'person_day') {
                $own = $records->filter(fn (AttendanceRecord $r) => (int) $r->site_id === $site && (int) $positionOf->get($r->assignment_id) === $position);

                if ($own->contains(fn (AttendanceRecord $r) => (bool) $r->needs_review)) {
                    $issues[] = __('bil::bil.issue.pending_attendance', ['site' => $sites->get($site)]);

                    continue;
                }

                $quantity = $own->whereNotNull('clock_in_at')->count();
            } else {
                $manual = $manual->merge($group->pluck('employee_id')->intersect($moved));
                $quantity = $group->pluck('employee_id')->unique()->diff($moved)->count();
            }

            if ($quantity > 0) {
                $lines[] = ['position_id' => $position, 'site_id' => $site, 'description' => mb_substr($names->get($position).' · '.$sites->get($site), 0, 200), 'unit' => $rate->unit,
                    'quantity' => $quantity, 'rate' => $rate->rate, 'amount' => $quantity * $rate->rate, 'rate_id' => $rate->id, 'source' => 'calculated'];
            }
        }

        return ['lines' => $lines, 'issues' => array_values(array_unique($issues)),
            'manual' => Employee::query()->whereIn('id', $manual->unique())->orderBy('employee_number')->pluck('employee_number')->all()];
    }

    /**
     * Karyawan dengan lebih dari satu kombinasi proyek, jabatan, dan site pada periode itu (di proyek mana pun).
     *
     * @param  list<int>  $employeeIds
     * @return list<int>
     */
    private function moved(array $employeeIds, string $from, string $to): array
    {
        return Assignment::query()->whereIn('employee_id', $employeeIds)->whereNull('cancelled_at')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
            ->get(['employee_id', 'project_id', 'position_id', 'site_id'])->groupBy('employee_id')
            ->filter(fn (Collection $own) => $own->unique(fn (Assignment $a) => $a->project_id.':'.$a->position_id.':'.$a->site_id)->count() > 1)->keys()->map(fn ($id) => (int) $id)->all();
    }

    /** Tarif terbaru yang berlaku pada awal periode: khusus jabatan, selain itu tarif bawaan proyek. */
    private function rate(Collection $rates, int $position): ?Rate
    {
        return $rates->where('position_id', $position)->last() ?? $rates->whereNull('position_id')->last();
    }
}
