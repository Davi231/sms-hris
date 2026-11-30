<?php

namespace App\Modules\Manpower;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\QuotaReader;
use App\Support\Locale\DateText;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Carbon;

/**
 * EX-MAN "overfill perlu izin" (keputusan pemilik proyek 2026-11-26): penempatan yang membuat sebuah slot melampaui kuota disahkan pada tanggal
 * mana pun dalam periodenya ditolak, kecuali pemegang MAN.review memberi alasan. Slot tanpa kuota atau berkuota campuran tidak dibatasi. TODO-DEC-01
 */
class QuotaCeiling
{
    public function __construct(private readonly QuotaReader $quotas, private readonly QuotaSlots $slots, private readonly AccessEvaluator $evaluator) {}

    /**
     * @param  Assignment  $row  periode yang diperiksa (boleh belum tersimpan)
     * @param  list<int>  $ignore  penempatan yang tidak dihitung (asal mutasi)
     * @return array{errors: array<string, string>, notes: array<string, string>}
     */
    public function check(Assignment $row, User $actor, array $ignore, ?string $reason): array
    {
        $date = $this->firstDateOver($row, $ignore);

        if ($date === null) {
            return ['errors' => [], 'notes' => []];
        }

        $reason = trim((string) $reason);
        $allowed = $reason !== '' && $this->evaluator->simulate($actor, 'MAN.review', new ManpowerRequest(['project_id' => $row->project_id, 'site_id' => $row->site_id]))->allowed;

        return $allowed
            ? ['errors' => [], 'notes' => ['overfill_reason' => mb_substr($reason, 0, 500)]]
            : ['errors' => ['overfill' => __('man::man.errors.overfill', ['date' => DateText::date($date)])], 'notes' => []];
    }

    /** @param list<int> $ignore */
    private function firstDateOver(Assignment $row, array $ignore): ?string
    {
        $start = $row->start_date->toDateString();
        $end = $row->end_date->toDateString();
        $others = fn () => Assignment::query()->whereNull('cancelled_at')->where('project_id', $row->project_id)->where('position_id', $row->position_id)
            ->where('employee_id', '!=', $row->employee_id)->whereNotIn('id', array_filter([...$ignore, $row->id]));
        // Jumlah hanya naik saat penempatan lain mulai, dan batas hanya berubah saat versi kuota mulai berlaku.
        $dates = collect([$start])
            ->merge($others()->whereDate('start_date', '>', $start)->whereDate('start_date', '<=', $end)->get()->map(fn (Assignment $a) => $a->start_date->toDateString()))
            ->merge(ProjectQuota::query()->where('project_id', $row->project_id)->where('position_id', $row->position_id)->where('status', 'active')
                ->whereDate('effective_from', '>', $start)->whereDate('effective_from', '<=', $end)->get()->map(fn (ProjectQuota $q) => $q->effective_from->toDateString()))
            ->unique()->sort();

        foreach ($dates as $date) {
            $lines = $this->quotas->linesOn($row->project_id, Carbon::parse($date))->where('position_id', $row->position_id)->values();
            $line = match ($this->slots->mode($lines)) {
                'site' => $lines->firstWhere('site_id', $row->site_id),
                'project' => $lines->firstWhere('site_id', null),
                default => null,
            };

            if ($line === null) {
                continue;
            }

            $taken = $others()->covering($date)->when($line->site_id !== null, fn ($q) => $q->where('site_id', $line->site_id))->distinct()->count('employee_id');

            if ($taken + 1 > $line->quota) {
                return $date;
            }
        }

        return null;
    }
}
