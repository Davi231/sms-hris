<?php

namespace App\Modules\Site\Actions;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\Models\SiteGeofence;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SITE-002/003: menerbitkan kebijakan lokasi mulai tanggal efektif (tanggal lokal site, tidak pernah mundur).
 *  - Site draf: satu versi yang diperbaiki di tempat (belum pernah dipakai).
 *  - Site aktif: alasan wajib; versi yang sudah berlaku ditutup sehari sebelum versi baru. Versi terjadwal yang BELUM berlaku
 *    digantikan di tempat (nilai lama tetap ada di riwayat).
 * TODO-DEC-02: tanpa approval orang kedua (keputusan pemilik proyek 2026-11-26).
 */
class PublishGeofence
{
    use Idempotent;

    public function __construct(private readonly SiteAccess $access, private readonly SiteRules $rules, private readonly AuditLogger $audit) {}

    /** @param array{mode?: string, latitude?: mixed, longitude?: mixed, radius_m?: mixed, effective_from?: string, reason?: ?string} $data */
    public function handle(User $actor, Site $site, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?SiteGeofence
    {
        Gate::forUser($actor)->authorize('SITE.manage', $this->access->subject($actor, $site, 'SITE.manage'));

        $result = null;

        $this->once('site.geofence.'.$idempotencyKey, function () use ($actor, $site, $data, $expectedVersion, &$result) {
            $locked = Site::query()->lockForUpdate()->findOrFail($site->id);
            RecordVersion::assert($expectedVersion, SiteGeofence::query()->where('site_id', $locked->id)->get());

            if ($locked->status === 'inactive') {
                throw ValidationException::withMessages(['site' => __('site::site.errors.not_editable')]);
            }

            $fence = $this->rules->geofence($data, $locked);
            $reason = $locked->status === 'active' ? SiteRules::reason($data['reason'] ?? null) : (trim((string) ($data['reason'] ?? '')) ?: null);
            $versions = SiteGeofence::query()->where('site_id', $locked->id)->orderByDesc('version')->lockForUpdate()->get();
            $latest = $versions->first();
            $from = $fence['effective_from']->toDateString();
            $replace = $latest !== null && ($locked->status === 'draft' || $latest->effective_from->toDateString() > $locked->today()) ? $latest : null;
            $previous = $replace === null ? $latest : $versions->get(1);

            if ($previous !== null && $from <= $previous->effective_from->toDateString()) {
                throw ValidationException::withMessages(['effective_from' => __('site::site.errors.date_after', ['date' => DateText::date($previous->effective_from)])]);
            }

            $row = $replace ?? new SiteGeofence(['site_id' => $locked->id, 'version' => (int) $versions->max('version') + 1]);
            $before = $replace === null ? null : $replace->only(['mode', 'latitude', 'longitude', 'radius_m']) + ['effective_from' => $replace->effective_from->toDateString()];
            $row->fill($fence + ['reason' => $reason ? mb_substr($reason, 0, 500) : null, 'created_by' => $actor->getKey()])->save();
            $previous?->update(['effective_to' => $fence['effective_from']->copy()->subDay()]);

            $after = ['effective_from' => $from] + array_diff_key($fence, ['effective_from' => 1]);
            SiteChange::create(['site_id' => $locked->id, 'kind' => 'geofence', 'summary' => ['version' => $row->version, 'after' => $after, 'replaced' => $before], 'reason' => $row->reason, 'actor_id' => $actor->getKey()]);
            $this->audit->record('site.geofence.published', actor: $actor, object: $locked, critical: true, version: $row->version, metadata: $after);

            $result = $row->fresh();
        });

        return $result;
    }
}
