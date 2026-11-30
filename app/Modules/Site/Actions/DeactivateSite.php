<?php

namespace App\Modules\Site\Actions;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteIntegrations;
use App\Modules\Site\SiteRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SITE-004: Active → Inactive dengan alasan. Mencegah jadwal dan tautan proyek baru; tautan, kuota, geofence, dan riwayat tidak dihapus.
 * Ditolak selama masih ada penempatan yang belum selesai di site itu (keputusan pemilik proyek 2026-11-28, TODO-DEC-01).
 * Aktivasi ulang tidak ada di PRD.
 */
class DeactivateSite
{
    use Idempotent;

    public function __construct(private readonly SiteAccess $access, private readonly SiteIntegrations $integrations, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Site $site, ?string $reason, string $idempotencyKey): ?Site
    {
        Gate::forUser($actor)->authorize('SITE.manage', $this->access->subject($actor, $site, 'SITE.manage'));

        $result = null;

        $this->once('site.deactivate.'.$idempotencyKey, function () use ($actor, $site, $reason, &$result) {
            $locked = Site::query()->lockForUpdate()->findOrFail($site->id);
            $reason = SiteRules::reason($reason);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['site' => __('site::site.errors.not_active')]);
            }

            // Dihitung seluruhnya (termasuk di luar scope pelaku), tanpa menyebut siapa atau berapa.
            if ($this->integrations->openUsage($locked->id) > 0) {
                throw ValidationException::withMessages(['site' => __('site::site.errors.in_use')]);
            }

            $locked->fill(['status' => 'inactive', 'deactivated_at' => now(), 'deactivation_reason' => $reason, 'last_edited_by' => $actor->getKey()])->save();

            SiteChange::create(['site_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => 'active', 'to' => 'inactive'], 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('site.deactivated', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
