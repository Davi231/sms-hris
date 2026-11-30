<?php

namespace App\Modules\Site\Actions;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SITE-001: site baru (draf) atau perubahan. Draf: semua isian kecuali kode. Aktif: zona waktu terkunci dan PIC wajib tetap ada.
 * Nonaktif: tidak diubah. Membuat site atau memindahkannya ke wilayah lain butuh scope company atau wilayah tujuan.
 * TODO-DEC-01: format kode dan isian yang boleh diubah per status.
 */
class SaveSite
{
    use Idempotent;

    private const FIELDS = ['name', 'address', 'timezone', 'region_id', 'pic_user_id'];

    public function __construct(private readonly SiteAccess $access, private readonly SiteRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name?: string, address?: string, timezone?: string, region_id?: ?int, pic_user_id?: ?int} $data */
    public function handle(User $actor, ?Site $site, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Site
    {
        $incoming = array_intersect_key($data, array_flip(self::FIELDS));
        foreach (['region_id', 'pic_user_id'] as $field) {
            if (array_key_exists($field, $incoming)) {
                $incoming[$field] = $incoming[$field] ? (int) $incoming[$field] : null;
            }
        }
        foreach (['name', 'address', 'timezone'] as $field) {
            if (array_key_exists($field, $incoming)) {
                $incoming[$field] = trim((string) $incoming[$field]);
            }
        }

        if ($site === null) {
            $this->authorizeRegion($actor, $incoming['region_id'] ?? null);
        } else {
            Gate::forUser($actor)->authorize('SITE.manage', $this->access->subject($actor, $site, 'SITE.manage'));

            // Dicek di luar transaksi agar penolakannya tetap tercatat di audit (dicek lagi di bawah setelah baris dikunci).
            if (array_key_exists('region_id', $incoming) && $incoming['region_id'] !== Site::query()->whereKey($site->id)->first()?->region_id) {
                $this->authorizeRegion($actor, $incoming['region_id']);
            }
        }

        $result = null;

        $this->once('site.save.'.$idempotencyKey, function () use ($actor, $site, $data, $incoming, $expectedVersion, &$result) {
            if ($site === null) {
                $row = new Site($incoming + ['code' => strtoupper(trim((string) ($data['code'] ?? ''))), 'status' => 'draft', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
                $this->rules->assertSite($row);
                $row->save();
                SiteChange::create(['site_id' => $row->id, 'kind' => 'status', 'summary' => ['from' => null, 'to' => 'draft'], 'actor_id' => $actor->getKey()]);
                $this->audit->record('site.created', actor: $actor, object: $row, critical: true, metadata: ['code' => $row->code]);

                return $result = $row->fresh();
            }

            $row = Site::query()->lockForUpdate()->findOrFail($site->id);
            RecordVersion::assert($expectedVersion, $row);

            if ($row->status === 'inactive') {
                throw ValidationException::withMessages(['site' => __('site::site.errors.not_editable')]);
            }

            $before = $row->only(self::FIELDS);
            $row->fill($incoming);
            $changed = array_values(array_filter(self::FIELDS, fn ($field) => $row->isDirty($field)));

            if ($row->status === 'active' && in_array('timezone', $changed, true)) {
                throw ValidationException::withMessages(['timezone' => __('site::site.errors.timezone_locked')]);
            }

            if (in_array('region_id', $changed, true)) {
                $this->authorizeRegion($actor, $row->region_id);
            }

            $this->rules->assertSite($row);
            $row->last_edited_by = $actor->getKey();
            $row->save();

            if ($changed !== []) {
                $summary = [];
                foreach ($changed as $field) {
                    $summary[$field] = ['before' => $before[$field] ?? null, 'after' => $row->{$field}];
                }
                SiteChange::create(['site_id' => $row->id, 'kind' => 'profile', 'summary' => $summary, 'actor_id' => $actor->getKey()]);
                $this->audit->record('site.updated', actor: $actor, object: $row, critical: true, metadata: ['fields' => $changed]);
            }

            $result = $row->fresh();
        });

        return $result;
    }

    /** Wilayah tujuan harus dalam scope; tanpa wilayah hanya scope company. */
    private function authorizeRegion(User $actor, ?int $regionId): void
    {
        Gate::forUser($actor)->authorize('SITE.manage', new SimulatedResource($regionId ? ['region' => [$regionId]] : []));
    }
}
