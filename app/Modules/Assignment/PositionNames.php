<?php

namespace App\Modules\Assignment;

use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\OrgGraph;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Collection;

/** Nama jabatan untuk tampilan: versi berlaku hari ini, atau kode bila belum ada. */
class PositionNames
{
    public function __construct(private readonly OrgGraph $graph) {}

    /** @param list<int> $ids @return Collection<int, string> */
    public function for(array $ids): Collection
    {
        $current = $this->graph->positionsOn(BusinessDate::now());

        return OrgPosition::query()->whereIn('id', $ids)->get()->mapWithKeys(fn (OrgPosition $p) => [$p->id => $current->get($p->id)?->name ?? $p->code])->sort();
    }
}
