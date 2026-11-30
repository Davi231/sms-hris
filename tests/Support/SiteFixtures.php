<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Site\Actions\ActivateSite;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\Actions\SaveRegion;
use App\Modules\Site\Actions\SaveSite;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;

/** Pembantu test SITE: wilayah, site draf, geofence, dan site aktif. Koordinat contoh saja (bukan data client). */
final class SiteFixtures
{
    /** Sekaligus menyiapkan ORG, CLI, dan PRO (site dipakai proyek). */
    public static function boot(): void
    {
        ProjectFixtures::boot();
    }

    public static function manager(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SITE.view', 'SITE.manage'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['SITE.view'], $scopes);
    }

    public static function region(?string $code = null, array $data = []): Region
    {
        $code ??= 'WIL'.random_int(1000, 99999);

        return app(SaveRegion::class)->handle(self::manager(), null, $data + ['code' => $code, 'name' => 'Wilayah '.$code], 'rg-'.uniqid());
    }

    /** @return array<string, mixed> */
    public static function data(array $override = []): array
    {
        return $override + ['code' => 'ST'.random_int(1000, 999999), 'name' => 'Gedung Contoh', 'address' => 'Jalan Contoh 1', 'timezone' => 'Asia/Jakarta',
            'pic_user_id' => array_key_exists('pic_user_id', $override) ? null : User::factory()->create()->id];
    }

    public static function draft(?User $actor = null, array $override = []): Site
    {
        return app(SaveSite::class)->handle($actor ?? self::manager(), null, self::data($override), 'st-'.uniqid());
    }

    /** @return array<string, mixed> */
    public static function fence(array $override = []): array
    {
        return $override + ['mode' => 'fixed', 'latitude' => '-6.2000000', 'longitude' => '106.8166667', 'radius_m' => 100, 'effective_from' => now('Asia/Jakarta')->toDateString(), 'reason' => 'Penetapan lokasi'];
    }

    public static function geofence(Site $site, array $override = [], ?User $actor = null): ?SiteGeofence
    {
        return app(PublishGeofence::class)->handle($actor ?? self::manager(), $site->fresh(), self::fence($override), 'gf-'.uniqid());
    }

    public static function active(?User $actor = null, array $override = [], array $fence = []): Site
    {
        $actor ??= self::manager();
        $site = self::draft($actor, $override);
        self::geofence($site, $fence + ['effective_from' => now($site->timezone)->toDateString()], $actor);
        app(ActivateSite::class)->handle($actor, $site->fresh(), 'Siap dipakai', 'ac-'.uniqid());

        return $site->fresh();
    }
}
