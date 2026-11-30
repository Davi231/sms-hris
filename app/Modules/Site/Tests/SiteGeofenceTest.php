<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\GeofenceReader;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\Models\SiteGeofence;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\SiteFixtures as F;

/*
| SITE-002 geofence (koordinat + radius tervalidasi, bertanggal efektif) dan SITE-003 mode lokasi tetap/mobile.
| UAT-SITE: perubahan radius hari ini tidak mengubah validasi absensi kemarin.
*/

beforeEach(fn () => F::boot());

afterEach(fn () => Carbon::setTestNow());

/** Tanggal lokal site (default Asia/Jakarta). */
function siteDay(int $plus = 0, string $tz = 'Asia/Jakarta'): string
{
    return now($tz)->addDays($plus)->toDateString();
}

it('does not change yesterday when the radius changes today (UAT-SITE)', function () {
    Carbon::setTestNow('2026-12-01 03:00:00');
    $site = F::active(null, [], ['radius_m' => 100]);
    Carbon::setTestNow('2026-12-10 03:00:00');

    F::geofence($site, ['radius_m' => 250, 'effective_from' => '2026-12-10']);

    $reader = app(GeofenceReader::class);
    expect($reader->on($site->id, '2026-12-09')->radius_m)->toBe(100)->and($reader->on($site->id, '2026-12-10')->radius_m)->toBe(250)
        ->and($reader->on($site->id, '2027-06-01')->radius_m)->toBe(250)->and($reader->on($site->id, '2026-11-30'))->toBeNull()
        ->and(SiteGeofence::count())->toBe(2)->and(SiteGeofence::orderBy('version')->first()->effective_to->toDateString())->toBe('2026-12-09');
});

it('judges "today" by the site time zone', function () {
    Carbon::setTestNow('2026-12-01 16:30:00'); // 23:30 WIB, tetapi sudah 2 Desember di WIT
    $site = F::draft(null, ['timezone' => 'Asia/Jayapura']);

    expect(fn () => F::geofence($site, ['effective_from' => '2026-12-01']))->toThrow(ValidationException::class)
        ->and(F::geofence($site, ['effective_from' => '2026-12-02'])->effective_from->toDateString())->toBe('2026-12-02');
});

it('stores a fixed location with its coordinates and radius, and audits it', function () {
    $site = F::draft();

    $row = F::geofence($site, ['latitude' => -8.65, 'longitude' => '115.2166667', 'radius_m' => '75']);

    expect($row->mode)->toBe('fixed')->and((float) $row->latitude)->toBe(-8.65)->and((float) $row->longitude)->toBe(115.2166667)->and($row->radius_m)->toBe(75)->and($row->version)->toBe(1)
        ->and(SiteChange::where('site_id', $site->id)->where('kind', 'geofence')->count())->toBe(1)->and(AuditLog::where('action', 'site.geofence.published')->count())->toBe(1);
});

it('stores a mobile location without coordinates or radius (SITE-003)', function () {
    $row = F::geofence(F::draft(), ['mode' => 'mobile']);

    expect($row->mode)->toBe('mobile')->and($row->latitude)->toBeNull()->and($row->longitude)->toBeNull()->and($row->radius_m)->toBeNull();
});

it('rejects bad coordinates, radius, mode, and dates', function (array $override, string $field) {
    $site = F::draft();

    try {
        F::geofence($site, $override);
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toContain($field);
    }

    expect(SiteGeofence::count())->toBe(0);
})->with([
    'latitude too high' => [['latitude' => 90.1], 'latitude'],
    'latitude too low' => [['latitude' => -91], 'latitude'],
    'latitude missing' => [['latitude' => null], 'latitude'],
    'latitude text' => [['latitude' => 'selatan'], 'latitude'],
    'latitude decimal comma' => [['latitude' => '-6,2'], 'latitude'],
    'longitude too high' => [['longitude' => 180.5], 'longitude'],
    'longitude missing' => [['longitude' => ''], 'longitude'],
    'radius missing' => [['radius_m' => null], 'radius_m'],
    'radius zero' => [['radius_m' => 0], 'radius_m'],
    'radius negative' => [['radius_m' => -5], 'radius_m'],
    'radius fraction' => [['radius_m' => '10.5'], 'radius_m'],
    'radius above the limit' => [['radius_m' => 100001], 'radius_m'],
    'unknown mode' => [['mode' => 'bebas'], 'mode'],
    'date in the past' => [['effective_from' => '2000-01-01'], 'effective_from'],
    'date nonsense' => [['effective_from' => 'besok'], 'effective_from'],
]);

it('reads the radius limits from versioned parameters', function () {
    SystemParameter::create(['key' => 'site.geofence.radius_max_m', 'version' => 1, 'value' => 50, 'effective_from' => BusinessDate::now()->subDay()->toDateString(), 'status' => 'approved']);
    $site = F::draft();

    expect(fn () => F::geofence($site, ['radius_m' => 51]))->toThrow(ValidationException::class)->and(F::geofence($site, ['radius_m' => 50])->radius_m)->toBe(50);
});

it('corrects the single version of a draft site in place', function () {
    $site = F::draft();
    F::geofence($site, ['radius_m' => 100]);

    F::geofence($site, ['radius_m' => 120]);

    expect(SiteGeofence::where('site_id', $site->id)->count())->toBe(1)->and(SiteGeofence::sole()->radius_m)->toBe(120)
        ->and(SiteChange::where('site_id', $site->id)->where('kind', 'geofence')->count())->toBe(2);
});

it('needs a reason and a later date to change an active site', function () {
    $site = F::active();

    expect(fn () => F::geofence($site, ['effective_from' => siteDay(3), 'reason' => ' ']))->toThrow(ValidationException::class)
        ->and(fn () => F::geofence($site, ['effective_from' => siteDay()]))->toThrow(ValidationException::class) // versi hari ini sudah berlaku
        ->and(F::geofence($site, ['effective_from' => siteDay(1)])->version)->toBe(2)->and(SiteGeofence::where('site_id', $site->id)->count())->toBe(2);
});

it('replaces a scheduled version that has not taken effect, keeping history intact', function () {
    $site = F::active(null, [], ['radius_m' => 100]);
    F::geofence($site, ['radius_m' => 200, 'effective_from' => siteDay(10)]);

    $fixed = F::geofence($site, ['radius_m' => 150, 'effective_from' => siteDay(2)]);

    $reader = app(GeofenceReader::class);
    expect(SiteGeofence::where('site_id', $site->id)->count())->toBe(2)->and($fixed->version)->toBe(2)
        ->and($reader->on($site->id, siteDay(1))->radius_m)->toBe(100)->and($reader->on($site->id, siteDay(2))->radius_m)->toBe(150)->and($reader->on($site->id, siteDay(30))->radius_m)->toBe(150)
        ->and(fn () => F::geofence($site, ['effective_from' => siteDay()]))->toThrow(ValidationException::class);
});

it('refuses an inactive site, and users without the permission or scope', function () {
    $site = F::active();
    $publish = fn ($actor, $target) => app(PublishGeofence::class)->handle($actor, $target->fresh(), F::fence(['effective_from' => siteDay(5)]), 'x-'.uniqid());

    expect(fn () => $publish(F::viewer(), $site))->toThrow(AuthorizationException::class)
        ->and(fn () => $publish(F::manager([['site', $site->id + 99]]), $site))->toThrow(AuthorizationException::class)
        ->and($publish(F::manager([['site', $site->id]]), $site)->version)->toBe(2);

    $site->update(['status' => 'inactive']);
    expect(fn () => $publish(F::manager(), $site))->toThrow(ValidationException::class);
});

it('runs once per idempotency key', function () {
    $actor = F::manager();
    $site = F::draft($actor);
    $publish = fn () => app(PublishGeofence::class)->handle($actor, $site, F::fence(), 'same');

    $publish();
    expect($publish())->toBeNull()->and(SiteChange::where('kind', 'geofence')->count())->toBe(1);
});
