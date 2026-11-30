<?php

namespace App\Modules\Assignment;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Titik sambung ASN dengan modul yang membatasi penempatan (MAN: plafon kuota). Tiap pemeriksa:
 * fn (Assignment $periode, User $actor, list<int> $ignore, ?string $alasan): array{errors: array<string, string>, notes: array<string, string>}.
 * `notes` (mis. alasan melampaui kuota) dicatat di riwayat dan audit penempatan.
 */
class AssignmentIntegrations
{
    /** @var list<Closure> */
    private array $ceilings = [];

    /** @var list<Closure> */
    private array $periodGuards = [];

    /** fn (Assignment $penempatan, string $hariTerakhir): ?string pesan galat bila ada data sesudah hari terakhir yang baru (SHF: jadwal terbit). */
    public function registerPeriodGuard(Closure $check): void
    {
        $this->periodGuards[] = $check;
    }

    /** @throws ValidationException */
    public function assertPeriodFree(Assignment $assignment, string $lastDay, string $field): void
    {
        foreach ($this->periodGuards as $check) {
            if (($message = $check($assignment, $lastDay)) !== null) {
                throw ValidationException::withMessages([$field => $message]);
            }
        }
    }

    public function registerCeiling(Closure $check): void
    {
        $this->ceilings[] = $check;
    }

    /** @param list<int> $ignore @return array{errors: array<string, string>, notes: array<string, string>} */
    public function check(Assignment $period, User $actor, array $ignore, ?string $reason): array
    {
        $result = ['errors' => [], 'notes' => []];

        foreach ($this->ceilings as $check) {
            $found = $check($period, $actor, $ignore, $reason);
            $result['errors'] += $found['errors'];
            $result['notes'] += $found['notes'];
        }

        return $result;
    }
}
