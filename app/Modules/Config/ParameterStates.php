<?php

namespace App\Modules\Config;

use App\Modules\Config\Models\SystemParameter;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Status turunan (WF-CFG): draft | validated | scheduled (Approved, belum berlaku) | effective | retired.
 * Diturunkan dari tanggal dan versi lain, jadi baris lama tidak pernah diubah dan histori tetap.
 */
class ParameterStates
{
    /** @param Collection<int, SystemParameter> $rows @return Collection<int, string> id => status */
    public static function for(Collection $rows, CarbonInterface $on): Collection
    {
        $today = $on->toDateString();
        $approved = $rows->where('status', 'approved')->groupBy('key');

        return $rows->mapWithKeys(function (SystemParameter $row) use ($approved, $today) {
            if ($row->status !== 'approved') {
                return [$row->id => $row->status];
            }

            $from = $row->effective_from->toDateString();

            if ($from > $today) {
                return [$row->id => 'scheduled'];
            }

            if ($row->effective_to !== null && $row->effective_to->toDateString() < $today) {
                return [$row->id => 'retired'];
            }

            $superseded = $approved->get($row->key, collect())->contains(function (SystemParameter $other) use ($row, $from, $today) {
                $otherFrom = $other->effective_from->toDateString();

                return $other->id !== $row->id && $otherFrom <= $today && ($otherFrom > $from || ($otherFrom === $from && $other->version > $row->version));
            });

            return [$row->id => $superseded ? 'retired' : 'effective'];
        });
    }
}
