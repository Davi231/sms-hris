<?php

namespace App\Modules\Asset\Actions;

use App\Models\User;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Tambah atau kurangi stok barang habis pakai dengan alasan. Stok tidak boleh negatif. */
class AdjustStock
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Asset $asset, mixed $change, ?string $reason, string $idempotencyKey): ?Asset
    {
        Gate::forUser($actor)->authorize('AST.manage', $asset);
        $reason = trim((string) $reason);

        if (! preg_match('/^-?\d{1,6}$/', trim((string) $change)) || (int) $change === 0 || $reason === '') {
            AssetRules::fail('change', 'stock_input');
        }

        $result = null;

        $this->once('ast.stock.'.$asset->id.'.'.$idempotencyKey, function () use ($actor, $asset, $change, $reason, &$result) {
            $row = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if ($row->isUnit() || $row->status === 'retired') {
                AssetRules::fail('change', 'not_consumable');
            }

            if ($row->stock + (int) $change < 0) {
                AssetRules::fail('change', 'stock_short', ['stock' => $row->stock]);
            }

            $row->update(['stock' => $row->stock + (int) $change]);
            DB::table('ast_stock_moves')->insert(['asset_id' => $row->id, 'change' => (int) $change, 'reason' => mb_substr($reason, 0, 300), 'actor_id' => $actor->getKey(), 'created_at' => now()]);
            $this->audit->record('asset.stock_changed', actor: $actor, object: $row, metadata: ['change' => (int) $change, 'reason' => $reason]);
            $result = $row;
        });

        return $result;
    }
}
