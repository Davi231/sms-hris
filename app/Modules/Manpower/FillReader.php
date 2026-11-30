<?php

namespace App\Modules\Manpower;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use Illuminate\Support\Collection;

/**
 * Keterisian satu permintaan. Kursi yang dibuatkan penggantian dipindahkan ke permintaan pengganti: berkurang dari yang dibutuhkan dan
 * penempatan yang digantikan tidak dihitung lagi, sehingga tidak ada kursi yang dihitung dua kali (MAN-004).
 */
class FillReader
{
    /**
     * Penempatan yang digantikan oleh penggantian yang masih hidup.
     *
     * @return list<int>
     */
    public function replaced(ManpowerRequest $request): array
    {
        return ManpowerRequest::query()->where('parent_request_id', $request->id)->whereNotIn('status', ManpowerRequest::DEAD)
            ->pluck('replaced_assignment_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @param list<int> $alsoReplaced penggantian yang sedang dibuat dan belum tersimpan */
    public function required(ManpowerRequest $request, array $alsoReplaced = []): int
    {
        return max(0, $request->quantity - count(array_unique(array_merge($this->replaced($request), $alsoReplaced))));
    }

    /** Penempatan tertaut yang masih dihitung (tautan aktif, tidak dibatalkan, tidak digantikan). @param list<int> $alsoReplaced */
    public function linked(ManpowerRequest $request, array $alsoReplaced = [])
    {
        return Assignment::query()->whereNull('cancelled_at')
            ->whereIn('id', ManpowerFill::query()->where('request_id', $request->id)->whereNull('unlinked_at')->select('assignment_id'))
            ->whereNotIn('id', array_merge($this->replaced($request), $alsoReplaced));
    }

    /** Kursi yang belum terisi pada tanggal itu. @param list<int> $alsoReplaced */
    public function outstanding(ManpowerRequest $request, string $date, array $alsoReplaced = []): int
    {
        $filled = $this->linked($request, $alsoReplaced)->covering($date)->distinct()->count('employee_id');

        return max(0, $this->required($request, $alsoReplaced) - $filled);
    }

    /** @return array{status: string, filled: int, required: int} status: status simpan, atau approved | partial | filled untuk yang disetujui */
    public function progress(ManpowerRequest $request): array
    {
        $required = $this->required($request);
        $filled = $this->linked($request)->withStatus('active')->distinct()->count('employee_id');
        $status = $request->getAttribute('status');

        if ($status === 'approved') {
            $status = match (true) {
                $filled >= $required => 'filled',
                $filled > 0 => 'partial',
                default => 'approved',
            };
        }

        return ['status' => $status, 'filled' => $filled, 'required' => $required];
    }

    /** Penempatan tertaut yang sudah berakhir dan belum dibuatkan penggantian. @return Collection<int, Assignment> */
    public function needingReplacement(ManpowerRequest $request): Collection
    {
        return $this->linked($request)->withStatus('ended')->orderBy('end_date')->get();
    }
}
