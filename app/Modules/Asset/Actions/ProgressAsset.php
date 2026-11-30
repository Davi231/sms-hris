<?php

namespace App\Modules\Asset\Actions;

use App\Models\User;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Selesai diperbaiki atau pensiunkan aset, dengan alasan. */
class ProgressAsset
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** langkah => status asal */
    public const STEPS = ['repaired' => ['repair'], 'retire' => ['available', 'repair', 'lost']];

    public function handle(User $actor, Asset $asset, string $step, ?string $reason, string $idempotencyKey): ?Asset
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        Gate::forUser($actor)->authorize('AST.manage', $asset);
        $reason = trim((string) $reason);

        if ($reason === '') {
            AssetRules::fail('reason', 'reason');
        }

        $result = null;

        $this->once('ast.'.$step.'.'.$asset->id.'.'.$idempotencyKey, function () use ($actor, $asset, $step, $reason, &$result) {
            $row = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if (! in_array($row->status, self::STEPS[$step], true)) {
                AssetRules::fail('reason', 'step');
            }

            $row->update($step === 'repaired' ? ['status' => 'available', 'condition' => 'good'] : ['status' => 'retired']);
            $this->audit->record('asset.'.$step, actor: $actor, object: $row, critical: true, metadata: ['reason' => $reason]);
            $result = $row;
        });

        return $result;
    }
}
