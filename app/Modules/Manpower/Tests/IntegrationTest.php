<?php

use App\Modules\Manpower\Actions\CloseManpowerRequest;
use App\Modules\Organization\OrgReferences;
use App\Modules\Project\Actions\CloseProject;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\StartClosing;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\ProjectFixtures;

/*
| Sambungan MAN: permintaan terbuka menghalangi penutupan proyek, lepas site, pemendekan periode, dan nonaktif jabatan; matriks role.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('blocks closing a project while a request is open, until it is closed', function () {
    $slot = F::slot(5);
    $request = F::approved($slot);
    F::draft($slot); // draf tidak menghalangi
    $manager = ProjectFixtures::manager();
    app(StartClosing::class)->handle($manager, $slot['project'], 'Selesai', 'c1');
    $close = fn () => app(CloseProject::class)->handle($manager, $slot['project']->fresh(), 'Selesai', true, 'cl-'.uniqid());

    $blockers = app(ProjectIntegrations::class)->blockers($slot['project']->id);
    expect($blockers['unknown'])->toBe(['open_transactions'])->and($blockers['known']['manpower_requests'])->toBe([['label' => $request->number()]])->and($close)->toThrow(ValidationException::class);

    app(CloseManpowerRequest::class)->handle(F::manager(), $request, 'Proyek selesai', 'cm1');
    expect($close()->status)->toBe('closed');
});

it('keeps the site linked and the project long enough while a request is open', function () {
    $slot = F::slot(5);
    $request = F::approved($slot, ['target_date' => AssignmentFixtures::day(60)]);
    $manager = ProjectFixtures::manager();
    // Kuota aktif juga memakai site; hilangkan agar yang diuji hanya permintaan.
    ProjectQuota::query()->update(['status' => 'cancelled']);
    $unlink = fn () => app(UnlinkProjectSite::class)->handle($manager, $slot['project']->fresh(), $slot['site']->id, 'u-'.uniqid());
    $shorten = fn (int $days) => app(SaveProject::class)->handle($manager, $slot['project']->fresh(), ['end_date' => AssignmentFixtures::day($days)], 'p-'.uniqid());

    expect($unlink)->toThrow(ValidationException::class)->and(fn () => $shorten(59))->toThrow(ValidationException::class)->and($shorten(60)->exists)->toBeTrue();

    app(CloseManpowerRequest::class)->handle(F::manager(), $request, 'Batal kebutuhan', 'cm1');
    expect($unlink()->is_active)->toBeFalse();
});

it('counts an open request as a reference to its position', function () {
    $slot = F::slot(5);
    $count = fn () => app(OrgReferences::class)->count('position', $slot['position'], BusinessDate::now());
    $before = $count();
    F::approved($slot);

    expect($count())->toBe($before + 1);
});

it('lets operations and coordinators view requests, and only operations managers approve', function () {
    $roles = RoleMatrix::roles();

    expect($roles['operations_manager']['permissions'])->toContain('MAN.view')->toContain('MAN.manage')->toContain('MAN.review')
        ->and($roles['area_coordinator']['permissions'])->toContain('MAN.view')->toContain('MAN.submit')->not->toContain('MAN.review')
        ->and($roles['recruitment_staff']['permissions'])->toContain('MAN.view')->not->toContain('MAN.manage')->not->toContain('MAN.submit');
});
