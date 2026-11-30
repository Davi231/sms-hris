<?php

namespace App\Modules\Manpower;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Project\QuotaReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * MAN-003 (H.1): per jabatan dan slot pada satu tanggal.
 *   kekurangan = max(0, kuota disahkan − employee unik dengan penempatan pada tanggal itu); persentase = terisi / kuota × 100 (kuota 0 = N/A).
 * `state`: ok | no_quota (kuota belum tersedia, bukan nol) | mixed (belum dapat dihitung).
 * `requested` = kursi terbuka dari permintaan yang diajukan atau disetujui.
 */
class FulfillmentReader
{
    public function __construct(private readonly QuotaReader $quotas, private readonly QuotaSlots $slots, private readonly FillReader $fills) {}

    /** @return Collection<int, array{project_id: int, position_id: int, site_id: ?int, quota: ?int, filled: int, shortage: ?int, fulfillment: ?float, overfill: int, requested: int, state: string}> */
    public function lines(Project $project, string $date): Collection
    {
        $placed = Assignment::query()->where('project_id', $project->id)->covering($date)->get(['employee_id', 'position_id', 'site_id']);
        $quotas = $this->quotas->linesOn($project->id, Carbon::parse($date))->values();
        $open = ManpowerRequest::query()->where('project_id', $project->id)->whereIn('status', ManpowerRequest::OPEN)->get();
        $positions = $quotas->pluck('position_id')->merge($placed->pluck('position_id'))->merge($open->pluck('position_id'))->map(fn ($id) => (int) $id)->unique()->sort()->values();

        return $positions->flatMap(function (int $position) use ($project, $date, $placed, $quotas, $open) {
            $lines = $quotas->where('position_id', $position)->values();
            $mode = $this->slots->mode($lines);
            $here = $placed->where('position_id', $position);
            $asked = $open->where('position_id', $position);
            $siteQuotas = $lines->whereNotNull('site_id')->keyBy('site_id');
            $wide = $lines->firstWhere('site_id', null);
            // Slot yang ditampilkan: null = "semua site".
            // Tanpa kuota apa pun, satu permintaan tanpa site membuat jabatan itu ditampilkan sebagai satu baris "semua site" (agar tidak terhitung ganda).
            $slots = match (true) {
                $mode === 'project', $mode === 'none' && $asked->contains('site_id', null) => collect([null]),
                $mode === 'mixed' => collect([null])->merge($siteQuotas->keys()),
                default => $siteQuotas->keys()->merge($here->pluck('site_id'))->merge($asked->pluck('site_id')->filter())->map(fn ($id) => (int) $id)->unique()->values(),
            };

            $all = $slots->all() === [null]; // satu-satunya baris mewakili seluruh proyek

            return $slots->map(function (?int $site) use ($project, $date, $position, $mode, $here, $asked, $siteQuotas, $wide, $all) {
                $quota = ($site === null ? $wide : $siteQuotas->get($site))?->quota;
                $filled = ($site === null ? $here : $here->where('site_id', $site))->pluck('employee_id')->unique()->count();
                $state = match (true) {
                    $mode === 'mixed' => 'mixed',
                    $quota === null => 'no_quota',
                    default => 'ok',
                };
                $requests = match (true) {
                    $all => $asked,
                    $site === null => $asked->whereNull('site_id'),
                    default => $asked->where('site_id', $site),
                };

                return [
                    'project_id' => $project->id, 'position_id' => $position, 'site_id' => $site, 'quota' => $quota, 'filled' => $filled,
                    'shortage' => $state === 'ok' ? max(0, $quota - $filled) : null,
                    'fulfillment' => $state === 'ok' && $quota > 0 ? round($filled / $quota * 100, 1) : null,
                    'overfill' => $state === 'ok' ? max(0, $filled - $quota) : 0,
                    'requested' => $requests->sum(fn (ManpowerRequest $r) => $this->fills->outstanding($r, $date)),
                    'state' => $state,
                ];
            });
        })->values();
    }
}
