<?php

namespace App\Modules\Leave;

use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveRequest;

/** Buku mutasi saldo. Dipanggil di dalam transaksi setelah baris saldo dikunci. */
class LeaveLedger
{
    private const MOVES = ['reserve' => [0, 1, 0], 'release' => [0, -1, 0], 'use' => [0, -1, 1], 'restore' => [0, 0, -1]];

    /** @return array{entitled: int, reserved: int, used: int, available: int} */
    public function summary(LeaveBalance $balance): array
    {
        $sum = $balance->entries()->reorder()->selectRaw('coalesce(sum(entitled), 0) as e, coalesce(sum(reserved), 0) as r, coalesce(sum(used), 0) as u')->toBase()->first();
        [$entitled, $reserved, $used] = [(int) $sum->e, (int) $sum->r, (int) $sum->u];

        return ['entitled' => $entitled, 'reserved' => $reserved, 'used' => $used, 'available' => $entitled - $reserved - $used];
    }

    /** Pemberian atau penyesuaian hak. */
    public function entitle(LeaveBalance $balance, string $kind, int $days, ?string $reason, ?int $actorId): void
    {
        $balance->entries()->create(['kind' => $kind, 'entitled' => $days, 'reason' => $reason, 'actor_id' => $actorId]);
    }

    /** Pergerakan karena permintaan: reserve | release | use | restore. Jenis tanpa saldo tidak punya mutasi. */
    public function move(LeaveRequest $request, string $kind, ?int $actorId, ?string $reason = null): void
    {
        if ($request->balance_id === null) {
            return;
        }

        LeaveBalance::query()->lockForUpdate()->findOrFail($request->balance_id);
        [$entitled, $reserved, $used] = array_map(fn (int $sign) => $sign * $request->days, self::MOVES[$kind]);
        $request->balance->entries()->create(['kind' => $kind, 'entitled' => $entitled, 'reserved' => $reserved, 'used' => $used, 'request_id' => $request->id, 'reason' => $reason, 'actor_id' => $actorId]);
    }
}
