<?php

namespace App\Modules\Recruitment;

use App\Modules\Assignment\PositionNames;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Collection;

/**
 * Pintu baca Career: hanya lowongan terbuka dan hanya kolom publik (tanpa nama klien, proyek, atau site; tanpa data internal).
 */
class VacancyBoard
{
    public function __construct(private readonly PositionNames $positions) {}

    /**
     * @param  array{q?: string, position?: int, location?: string, service?: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function open(array $filters = []): Collection
    {
        $like = '%'.addcslashes($filters['q'] ?? '', '%_\\').'%';

        $rows = Vacancy::query()->open()->with('project.serviceType')
            ->when(($filters['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like)->orWhere('location', 'like', $like)))
            ->when(($filters['position'] ?? 0) > 0, fn ($q) => $q->where('position_id', $filters['position']))
            ->when(($filters['location'] ?? '') !== '', fn ($q) => $q->where('location', $filters['location']))
            ->orderBy('closes_on')->orderByDesc('id')->get();

        return $this->present($rows)->when(($filters['service'] ?? '') !== '', fn (Collection $c) => $c->where('service', $filters['service'])->values());
    }

    /** @return array<string, mixed>|null null bila tidak terbuka */
    public function find(int $id): ?array
    {
        $row = Vacancy::query()->open()->with('project.serviceType')->find($id);

        return $row === null ? null : $this->present(collect([$row]))->first();
    }

    /** Data publik satu lowongan apa pun statusnya, untuk lamaran milik pelamar sendiri. @return array<string, mixed> */
    public function summary(Vacancy $vacancy): array
    {
        return $this->present(collect([$vacancy->loadMissing('project.serviceType')]))->first();
    }

    /** @param Collection<int, Vacancy> $rows @return Collection<int, array<string, mixed>> */
    private function present(Collection $rows): Collection
    {
        $names = $this->positions->for($rows->pluck('position_id')->unique()->values()->all());

        return $rows->map(fn (Vacancy $v) => ['id' => $v->id, 'number' => $v->number(), 'title' => $v->title, 'position_id' => $v->position_id, 'position' => $names->get($v->position_id),
            'service' => $v->project->serviceType->service_group, 'location' => $v->location, 'description' => $v->description, 'requirements' => $v->requirements,
            'quantity' => $v->quantity, 'closes_on' => $v->closes_on, 'open' => $v->isOpen()])->values();
    }
}
