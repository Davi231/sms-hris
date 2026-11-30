<?php

namespace App\Modules\Assessment;

use Illuminate\Support\Collection;

/** Total = jumlah(bobot x nilai / nilai maksimum). Satu kriteria belum diisi = total tidak ada, bukan nol (EX-ASM). */
final class ScoreMath
{
    /** @param Collection<int, Models\Criterion> $criteria  @param array<int|string, float|int> $scores */
    public static function total(Collection $criteria, array $scores): ?float
    {
        if ($criteria->isEmpty() || $criteria->contains(fn ($c) => ! array_key_exists($c->id, $scores))) {
            return null;
        }

        return round($criteria->sum(fn ($c) => $c->weight * $scores[$c->id] / $c->max_score), 2);
    }
}
