<?php

namespace App\Modules\Site\Actions;

use App\Models\User;
use App\Modules\Site\GeofenceReader;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-SITE: Draft → Active. Butuh PIC aktif, alamat, dan kebijakan lokasi yang berlaku hari ini (tanggal lokal site). Alasan wajib. */
class ActivateSite
{
    use Idempotent;

    public function __construct(private readonly SiteAccess $access, private readonly SiteRules $rules, private readonly GeofenceReader $fences, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Site $site, ?string $reason, string $idempotencyKey): ?Site
    {
        Gate::forUser($actor)->authorize('SITE.manage', $this->access->subject($actor, $site, 'SITE.manage'));

        $result = null;

        $this->once('site.activate.'.$idempotencyKey, function () use ($actor, $site, $reason, &$result) {
            $locked = Site::query()->lockForUpdate()->findOrFail($site->id);
            $reason = SiteRules::reason($reason);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['site' => __('site::site.errors.not_draft')]);
            }

            if ($locked->pic_user_id === null || ! $locked->pic?->isActive()) {
                throw ValidationException::withMessages(['pic_user_id' => __('site::site.errors.pic_required')]);
            }

            if ($this->fences->on($locked->id, $locked->today()) === null) {
                throw ValidationException::withMessages(['site' => __('site::site.errors.no_location')]);
            }

            $locked->status = 'active';
            $this->rules->assertSite($locked);
            $locked->fill(['activated_at' => now(), 'last_edited_by' => $actor->getKey()])->save();

            SiteChange::create(['site_id' => $locked->id, 'kind' => 'status', 'summary' => ['from' => 'draft', 'to' => 'active'], 'reason' => $reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('site.activated', actor: $actor, object: $locked, critical: true, metadata: ['reason' => $reason]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
