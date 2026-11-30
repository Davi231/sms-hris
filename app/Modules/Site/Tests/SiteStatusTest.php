<?php

use App\Modules\Site\Actions\ActivateSite;
use App\Modules\Site\Actions\DeactivateSite;
use App\Modules\Site\GeofenceReader;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\SiteGate;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\SiteFixtures as F;

/*
| WF-SITE Draft → Active → Inactive, dan SITE-004: nonaktif mencegah jadwal baru (SiteGate, dipakai SHF) sementara histori tetap terbaca.
*/

beforeEach(fn () => F::boot());

describe('activation', function () {
    it('activates a complete draft with a reason', function () {
        $actor = F::manager();
        $site = F::draft($actor);
        F::geofence($site);

        $active = app(ActivateSite::class)->handle($actor, $site->fresh(), 'Siap dipakai', 'a1');

        expect($active->status)->toBe('active')->and($active->activated_at)->not->toBeNull()
            ->and(SiteChange::where('site_id', $site->id)->where('kind', 'status')->latest('id')->first()->reason)->toBe('Siap dipakai')
            ->and(AuditLog::where('action', 'site.activated')->count())->toBe(1)->and(app(ActivateSite::class)->handle($actor, $site->fresh(), 'x', 'a1'))->toBeNull();
    });

    it('refuses without a reason, PIC, or a location policy in force today', function () {
        $actor = F::manager();
        $activate = fn (Site $s, string $reason = 'x') => app(ActivateSite::class)->handle($actor, $s->fresh(), $reason, 'a-'.uniqid());

        $noFence = F::draft($actor);
        $noPic = F::draft($actor, ['pic_user_id' => null]);
        F::geofence($noPic);
        $future = F::draft($actor);
        F::geofence($future, ['effective_from' => now('Asia/Jakarta')->addDays(3)->toDateString()]);
        $ok = F::draft($actor);
        F::geofence($ok);

        expect(fn () => $activate($noFence))->toThrow(ValidationException::class)->and(fn () => $activate($noPic))->toThrow(ValidationException::class)
            ->and(fn () => $activate($future))->toThrow(ValidationException::class)->and(fn () => $activate($ok, '  '))->toThrow(ValidationException::class)
            ->and(Site::where('status', 'active')->count())->toBe(0);
    });

    it('refuses an active or inactive site, and users without the permission or scope', function () {
        $actor = F::manager();
        $site = F::active($actor);
        $draft = F::draft($actor);
        F::geofence($draft);
        $activate = fn ($a, Site $s) => app(ActivateSite::class)->handle($a, $s->fresh(), 'x', 'a-'.uniqid());

        expect(fn () => $activate($actor, $site))->toThrow(ValidationException::class)
            ->and(fn () => $activate(F::viewer(), $draft))->toThrow(AuthorizationException::class)
            ->and(fn () => $activate(F::manager([['site', $draft->id + 99]]), $draft))->toThrow(AuthorizationException::class);
    });
});

describe('deactivation', function () {
    it('deactivates with a reason and keeps the history readable', function () {
        $actor = F::manager();
        $site = F::active($actor, [], ['radius_m' => 80]);

        expect(fn () => app(DeactivateSite::class)->handle($actor, $site, ' ', 'd0'))->toThrow(ValidationException::class);
        $off = app(DeactivateSite::class)->handle($actor, $site, 'Kontrak lokasi berakhir', 'd1');

        expect($off->status)->toBe('inactive')->and($off->deactivated_at)->not->toBeNull()->and($off->deactivation_reason)->toBe('Kontrak lokasi berakhir')
            ->and(Site::count())->toBe(1)->and(app(GeofenceReader::class)->on($site->id, now('Asia/Jakarta'))->radius_m)->toBe(80)
            ->and(AuditLog::where('action', 'site.deactivated')->count())->toBe(1)->and(app(DeactivateSite::class)->handle($actor, $off, 'x', 'd1'))->toBeNull();
    });

    it('only deactivates an active site, by someone with permission and scope', function () {
        $actor = F::manager();
        $draft = F::draft($actor);
        $site = F::active($actor);
        $off = fn ($a, Site $s) => app(DeactivateSite::class)->handle($a, $s->fresh(), 'x', 'd-'.uniqid());

        expect(fn () => $off($actor, $draft))->toThrow(ValidationException::class)->and(fn () => $off(F::viewer(), $site))->toThrow(AuthorizationException::class)
            ->and(fn () => $off(F::manager([['site', $site->id + 99]]), $site))->toThrow(AuthorizationException::class)->and($site->fresh()->status)->toBe('active');
    });

    it('stops new schedules on an inactive or draft site, and before the location policy starts (SITE-004)', function () {
        $actor = F::manager();
        $gate = app(SiteGate::class);
        $today = now('Asia/Jakarta');
        $draft = F::draft($actor);
        $site = F::active($actor);

        expect($gate->assertCanReceiveSchedules($site, $today)->is($site))->toBeTrue()
            ->and($gate->assertCanReceiveSchedules($site->id, $today->copy()->addMonth())->is($site))->toBeTrue()
            ->and(fn () => $gate->assertCanReceiveSchedules($draft, $today))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveSchedules($site, $today->copy()->subDay()))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveSchedules(999999, $today))->toThrow(ValidationException::class);

        app(DeactivateSite::class)->handle($actor, $site, 'Tutup', 'd1');
        expect(fn () => $gate->assertCanReceiveSchedules($site, $today))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveSchedules($site, $today->copy()->addMonth()))->toThrow(ValidationException::class);
    });
});
