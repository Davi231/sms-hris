<?php

use App\Modules\Assignment\PlacementCheck;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Project\Actions\SaveProject;
use App\Support\Concurrency\RecordVersion;
use App\Support\Locale\DateText;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\EmployeeFixtures;
use Tests\Support\ManpowerFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\SiteFixtures;

/*
| i18n (CLAUDE.md): tanggal mengikuti locale pengguna; waktu riwayat tingkat perusahaan ditampilkan dalam zona usaha (WIB) dengan labelnya.
| Nilai isian tanggal (`<input type="date">`) tetap ISO.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00'); // 10.00 WIB
    ManpowerFixtures::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** Teks yang terbaca pengguna: tanpa skrip dan tanpa atribut. */
function visibleText(string $html): string
{
    return html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html)));
}

it('formats dates and times by locale', function () {
    app()->setLocale('id');
    expect(DateText::date('2026-11-02'))->toBe('2 Nov 2026')->and(DateText::date(null))->toBeNull()->and(DateText::dateTime(now()))->toContain('2 Nov 2026')->toContain('10.00')->toContain('WIB')
        ->and(DateText::dateTime(now(), 'Asia/Jayapura'))->toContain('12.00')->toContain('WIT')
        ->and(DateText::value('2026-11-02'))->toBe('2 Nov 2026')->and(DateText::value('Gedung 2026-11'))->toBe('Gedung 2026-11')->and(DateText::value(7))->toBe(7)->and(DateText::value(null))->toBeNull();

    app()->setLocale('en');
    expect(DateText::date('2026-11-02'))->toBe('Nov 2, 2026')->and(DateText::dateTime(now()))->toContain('10:00 AM')->toContain('WIB');
});

it('shows no raw ISO date on any Phase 1 page', function (string $locale, string $expected) {
    $user = O::user(['CLI.view', 'PRO.view', 'PRO.manage', 'SITE.view', 'SITE.manage', 'ASN.view', 'ASN.manage', 'MAN.view', 'MAN.manage', 'EMP.view', 'EMP.update', 'ORG.view', 'ORG.update']);
    $user->forceFill(['locale' => $locale])->save();
    $slot = ManpowerFixtures::slot(5);
    $employee = A::employee();
    $placement = A::place($employee, $slot);
    $target = A::slot();
    $this->actingAs($user)->post(route('asn.mutate', $placement), ['slot' => $target['project']->id.':'.$target['site']->id, 'position_id' => $target['position'], 'location_mode' => 'site',
        'start_date' => A::day(20), 'end_date' => A::day(60), 'reason' => 'Rotasi', 'version' => RecordVersion::of($placement->fresh()), 'key' => 'm1'])->assertSessionHas('feedback.type', 'success');
    SiteFixtures::geofence($slot['site'], ['effective_from' => A::day(5)]);
    SiteFixtures::geofence($slot['site'], ['effective_from' => A::day(3)]);
    app(SaveProject::class)->handle($user, $slot['project'], ['end_date' => A::day(300)], 'p1');
    [$unit, $position] = EmployeeFixtures::org('PINDAH');
    app(ChangeEmployment::class)->handle(EmployeeFixtures::hr(), $employee, $unit, $position, A::day(9), null, 'e1');
    $request = ManpowerFixtures::approved($slot, ['quantity' => 1]);
    $orgUnit = O::unit('TAMPIL');

    $pages = [
        route('cli.show', [$slot['project']->client_id, 'tab' => 'profile']), route('pro.index'), route('pro.show', $slot['project']), route('pro.show', [$slot['project'], 'tab' => 'quotas']),
        route('pro.show', [$slot['project'], 'tab' => 'sites']), route('pro.show', [$slot['project'], 'tab' => 'history']), route('site.index'), route('site.show', [$slot['site'], 'tab' => 'location']),
        route('site.show', [$slot['site'], 'tab' => 'history']), route('asn.index'), route('asn.show', $placement), route('man.index', ['tab' => 'requests']), route('man.show', $request),
        route('emp.index'), route('emp.show', $employee), route('emp.show', [$employee, 'tab' => 'history']), route('emp.show', [$employee, 'tab' => 'placements']),
        route('org.units.show', $orgUnit), route('org.index', ['tab' => 'positions']),
    ];

    $raw = [];
    foreach ($pages as $page) {
        $text = visibleText($this->actingAs($user)->get($page)->assertOk()->getContent());

        if (preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/', $text, $found)) {
            $raw[$page] = array_values(array_unique($found[0]));
        }
    }

    expect($raw)->toBe([]);
    $this->actingAs($user)->get(route('asn.show', $placement))->assertSee($expected)->assertSee('value="2026-11-21"', false);
})->with([['id', '2 Nov 2026'], ['en', 'Nov 2, 2026']]);

it('formats dates inside error messages', function () {
    $employee = A::employee();
    A::place($employee);
    app()->setLocale('id');

    $errors = app(PlacementCheck::class)->conflicts(A::manager(), A::data(A::slot(), $employee));

    expect(implode(' ', $errors['start_date']))->toContain('2 Nov 2026')->not->toContain('2026-11-02');
});
