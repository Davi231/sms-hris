<?php

namespace App\Modules\Offboarding;

use App\Modules\Offboarding\Models\OffboardingCase;
use Illuminate\Support\Collection;

/** Pintu baca untuk modul lain: proses keluar yang sudah disetujui, yang terbaru per karyawan. */
class OffboardingReader
{
    /** @param list<int> $employeeIds @return Collection<int, array{last_day: string, revoked: bool}> berkunci id karyawan */
    public function latest(array $employeeIds): Collection
    {
        return OffboardingCase::query()->whereIn('employee_id', $employeeIds)->whereIn('status', [...OffboardingCase::RUNNING, 'offboarded', 'archived'])->orderBy('id')->get()
            ->keyBy('employee_id')->map(fn (OffboardingCase $c) => ['last_day' => $c->effective_date->toDateString(), 'revoked' => $c->access_revoked_at !== null]);
    }
}
