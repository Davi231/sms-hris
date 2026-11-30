<?php

namespace App\Modules\Organization;

use App\Modules\Config\Parameters;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Pembaca struktur organisasi per tanggal: versi yang berlaku = versi dengan status yang dihitung dan tanggal efektif terbaru
 * yang <= tanggal itu (versi lama tidak pernah diubah). Status default hanya `active`; pemeriksaan pengajuan juga menghitung `in_review`.
 */
class OrgGraph
{
    public const LIVE = ['active'];

    public const PENDING = ['active', 'in_review'];

    public function __construct(private readonly Parameters $parameters) {}

    public function maxDepth(): int
    {
        return (int) $this->parameters->get('org.max_depth'); // TODO-DEC-01
    }

    public function unitVersionOn(int $unitId, CarbonInterface $on, array $statuses = self::LIVE, ?int $excludeId = null): ?OrgUnitVersion
    {
        return OrgUnitVersion::query()->where('unit_id', $unitId)->whereIn('status', $statuses)->whereDate('effective_from', '<=', $on->toDateString())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    /** @return Collection<int, OrgUnitVersion> unit_id => versi berlaku (termasuk yang Inactive) */
    public function unitsOn(CarbonInterface $on, array $statuses = self::LIVE): Collection
    {
        return OrgUnitVersion::query()->with('unit')->whereIn('status', $statuses)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderBy('effective_from')->orderBy('version')->get()->keyBy('unit_id');
    }

    public function positionVersionOn(int $positionId, CarbonInterface $on, array $statuses = self::LIVE, ?int $excludeId = null): ?OrgPositionVersion
    {
        return OrgPositionVersion::query()->where('position_id', $positionId)->whereIn('status', $statuses)->whereDate('effective_from', '<=', $on->toDateString())
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))->orderByDesc('effective_from')->orderByDesc('version')->first();
    }

    /** @return Collection<int, OrgPositionVersion> position_id => versi berlaku */
    public function positionsOn(CarbonInterface $on, array $statuses = self::LIVE): Collection
    {
        return OrgPositionVersion::query()->with('position')->whereIn('status', $statuses)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderBy('effective_from')->orderBy('version')->get()->keyBy('position_id');
    }

    /** Id unit untuk pencocokan scope: unit itu, induknya, dan (bila parameter menyala) leluhurnya. TODO-DEC-01 */
    public function scopeUnitIds(?int $unitId, ?int $parentId, CarbonInterface $on): array
    {
        $ids = array_values(array_filter([$unitId, $parentId]));

        if ($this->parameters->get('org.unit_scope_includes_descendants') && $parentId !== null) {
            foreach ($this->ancestors($parentId, $on) as $ancestor) {
                $ids[] = $ancestor;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return list<int> leluhur (dari induk ke atas) pada tanggal itu, dibatasi kedalaman maksimum */
    public function ancestors(int $unitId, CarbonInterface $on, array $statuses = self::LIVE, array $override = []): array
    {
        $out = [];
        $seen = [$unitId => true];
        $current = $unitId;

        for ($i = 0; $i < $this->maxDepth() + 2; $i++) {
            $parent = array_key_exists($current, $override) ? $override[$current] : $this->unitVersionOn($current, $on, $statuses)?->parent_unit_id;

            if ($parent === null || isset($seen[$parent])) {
                break;
            }

            $out[] = $parent;
            $seen[$parent] = true;
            $current = $parent;
        }

        return $out;
    }

    /** @return list<int> unit turunan (semua tingkat) pada tanggal itu */
    public function descendants(int $unitId, CarbonInterface $on): array
    {
        $units = $this->unitsOn($on);
        $result = [];
        $queue = [$unitId];

        while ($queue) {
            $current = array_shift($queue);

            foreach ($units as $id => $version) {
                if ($version->parent_unit_id === $current && ! isset($result[$id]) && $id !== $unitId) {
                    $result[$id] = true;
                    $queue[] = $id;
                }
            }
        }

        return array_keys($result);
    }

    public function supervisorOn(int $userId, CarbonInterface $on, array $statuses = self::LIVE): ?int
    {
        return OrgSupervisorLink::query()->where('subject_user_id', $userId)->whereIn('status', $statuses)->whereDate('effective_from', '<=', $on->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('id')->first()?->supervisor_user_id;
    }

    /**
     * Bagan unit pada tanggal itu (hanya yang aktif), dibatasi $visibleIds (null = semua). Unit yang induknya tidak terlihat menjadi akar.
     *
     * @param  list<int>|null  $visibleIds
     * @return list<array{id: int, code: string, name: string, type: string, children: list<array>}>
     */
    public function tree(CarbonInterface $on, ?array $visibleIds = null): array
    {
        $units = $this->unitsOn($on)->filter(fn ($v) => $v->is_active && ($visibleIds === null || in_array($v->unit_id, $visibleIds, true)));
        $build = function (?int $parent) use (&$build, $units) {
            return $units->filter(fn ($v) => $v->parent_unit_id === $parent)->sortBy(fn ($v) => $v->name)->map(fn ($v) => [
                'id' => $v->unit_id, 'code' => $v->unit->code, 'name' => $v->name, 'type' => $v->unit->type, 'children' => $build($v->unit_id),
            ])->values()->all();
        };

        $roots = $units->filter(fn ($v) => $v->parent_unit_id === null || ! $units->has($v->parent_unit_id))->sortBy(fn ($v) => $v->name);

        return $roots->map(fn ($v) => ['id' => $v->unit_id, 'code' => $v->unit->code, 'name' => $v->name, 'type' => $v->unit->type, 'children' => $build($v->unit_id)])->values()->all();
    }

    /** Kelompok layanan (unit bertipe service_group) tempat unit ini berada pada tanggal itu: unit itu sendiri atau leluhur terdekat; null bila tidak ada. */
    public function serviceGroupOf(int $unitId, CarbonInterface $on): ?int
    {
        $types = OrgUnit::query()->whereIn('id', array_merge([$unitId], $this->ancestors($unitId, $on)))->pluck('type', 'id');

        foreach (array_merge([$unitId], $this->ancestors($unitId, $on)) as $id) {
            if (($types[$id] ?? null) === 'service_group') {
                return $id;
            }
        }

        return null;
    }

    /** @return list<int> akun bawahan (tidak langsung bila parameter transitif menyala) pada tanggal itu */
    public function subordinateIds(int $userId, CarbonInterface $on): array
    {
        $latest = [];

        foreach (OrgSupervisorLink::query()->where('status', 'active')->whereDate('effective_from', '<=', $on->toDateString())->orderBy('effective_from')->orderBy('id')->get() as $link) {
            $latest[$link->subject_user_id] = $link->supervisor_user_id;
        }

        $direct = [];
        foreach ($latest as $subject => $supervisor) {
            if ($supervisor !== null) {
                $direct[$supervisor][] = $subject;
            }
        }

        $result = [];
        $queue = [$userId];
        $transitive = (bool) $this->parameters->get('org.subordinates_transitive');

        while ($queue) {
            $current = array_shift($queue);

            foreach ($direct[$current] ?? [] as $child) {
                if (! isset($result[$child]) && $child !== $userId) {
                    $result[$child] = true;
                    $transitive && $queue[] = $child;
                }
            }
        }

        return array_keys($result);
    }
}
