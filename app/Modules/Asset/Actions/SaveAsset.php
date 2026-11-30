<?php

namespace App\Modules\Asset\Actions;

use App\Models\User;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** AST-001: inventaris dengan kode unik, kondisi, dan jenis. Jenis (unit/habis pakai) tidak dapat diubah. */
class SaveAsset
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?Asset $asset = null, ?string $version = null): ?Asset
    {
        $siteId = (int) ($data['site_id'] ?? 0) ?: null;
        $site = $siteId ? (Site::query()->find($siteId) ?? AssetRules::fail('site_id', 'site')) : null;
        // Tujuan baru harus berada dalam jangkauan; aset lama juga.
        Gate::forUser($actor)->authorize('AST.manage', new SimulatedResource($site ? ['site' => [$site->id], 'region' => array_values(array_filter([(int) $site->region_id]))] : []));

        if ($asset !== null) {
            Gate::forUser($actor)->authorize('AST.manage', $asset);
        }

        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $type = trim((string) ($data['type'] ?? ''));
        $kind = (string) ($data['kind'] ?? 'unit');

        if ($asset === null && (! preg_match('/^[A-Z0-9\/_-]{2,40}$/', $code) || ! in_array($kind, Asset::KINDS, true))) {
            AssetRules::fail('code', 'code');
        }

        if ($name === '' || mb_strlen($name) > 150 || $type === '' || mb_strlen($type) > 60) {
            AssetRules::fail('name', 'name');
        }

        $result = null;

        $this->once('ast.save.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $asset, $version, $data, $code, $name, $type, $kind, $site, &$result) {
            $values = ['name' => $name, 'type' => $type, 'site_id' => $site?->id, 'note' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500) ?: null];

            if ($asset === null) {
                if (Asset::query()->where('code', $code)->exists()) {
                    AssetRules::fail('code', 'code_taken');
                }

                $result = Asset::create($values + ['code' => $code, 'kind' => $kind, 'created_by' => $actor->getKey()]);
            } else {
                $row = Asset::query()->lockForUpdate()->findOrFail($asset->id);
                RecordVersion::assert((string) $version, $row);

                if ($row->status === 'retired') {
                    AssetRules::fail('name', 'retired');
                }

                $row->update($values);
                $result = $row;
            }

            $this->audit->record('asset.saved', actor: $actor, object: $result, metadata: ['code' => $result->code]);
        });

        return $result;
    }
}
