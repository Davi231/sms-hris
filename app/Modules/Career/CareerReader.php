<?php

namespace App\Modules\Career;

use App\Modules\Career\Models\Application;
use Illuminate\Support\Collection;

/** Pintu baca untuk Recruitment (ATS): lamaran pada satu lowongan, tanpa berkas CV (unduhan oleh Recruitment menyusul di ATS). */
class CareerReader
{
    /** @return Collection<int, array{id: int, reference: string, name: string, city: string, status: string, submitted_at: mixed}> */
    public function forVacancy(int $vacancyId): Collection
    {
        return Application::query()->where('vacancy_id', $vacancyId)->orderByDesc('submitted_at')->orderByDesc('id')->get()
            ->map(fn (Application $a) => ['id' => $a->id, 'reference' => $a->reference, 'name' => $a->snapshot['name'], 'city' => $a->snapshot['city'], 'status' => $a->getAttribute('status'), 'submitted_at' => $a->submitted_at]);
    }
}
