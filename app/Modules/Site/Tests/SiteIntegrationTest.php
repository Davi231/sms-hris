<?php

use App\Models\User;
use App\Modules\Client\ClientScope;
use App\Modules\Client\Models\Client;
use App\Modules\Project\Actions\LinkProjectSite;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Site\Actions\DeactivateSite;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures;
use Tests\Support\Rbac;
use Tests\Support\SiteFixtures as F;

/*
| Sambungan SITE: direktori site untuk PRO (hanya site Aktif; penautan butuh akses site lewat scope company/wilayah/site),
| foreign key site_id, dan scope wilayah klien.
*/

beforeEach(fn () => F::boot());

/** Pengelola proyek (company) tanpa izin site sama sekali. */
function projectOnlyManager(): User
{
    return O::user(['PRO.view', 'PRO.manage']);
}

/** Pengelola proyek (company) dengan akses lihat site pada scope tertentu. */
function linker(array $siteScopes): User
{
    $user = projectOnlyManager();
    Rbac::grant($user, Rbac::role('site-scope-'.$user->id, ['SITE.view']), $siteScopes);

    return $user;
}

it('offers PRO only active sites by name', function () {
    $actor = F::manager();
    $active = F::active($actor, ['name' => 'Gedung Aktif']);
    $draft = F::draft($actor, ['name' => 'Gedung Draf']);
    $directory = app(ProjectIntegrations::class)->siteDirectory();

    expect($directory)->not->toBeNull()->and($directory->options(now(), $actor))->toBe([$active->id => 'Gedung Aktif'])
        ->and($directory->exists($draft->id))->toBeTrue()->and($directory->isActive($draft->id, now()))->toBeFalse()->and($directory->isActive($active->id, now()))->toBeTrue()
        ->and($directory->name($draft->id))->toBe('Gedung Draf')->and($directory->exists(999999))->toBeFalse()->and($directory->name(999999))->toBeNull();
});

it('links an active site and refuses a draft or deactivated one', function () {
    $manager = linker([['company']]);
    $project = ProjectFixtures::active($manager);
    $site = F::active();
    $draft = F::draft();
    $link = fn (int $id) => app(LinkProjectSite::class)->handle($manager, $project->fresh(), $id, 'l-'.uniqid());

    expect($link($site->id)->is_active)->toBeTrue()->and(fn () => $link($draft->id))->toThrow(ValidationException::class);

    app(UnlinkProjectSite::class)->handle($manager, $project, $site->id, 'u1');
    app(DeactivateSite::class)->handle(F::manager(), $site, 'Tutup', 'd1');
    expect(fn () => $link($site->id))->toThrow(ValidationException::class)->and(ProjectSite::where('is_active', true)->count())->toBe(0);
});

it('does not let a project manager link a site they cannot reach by company, region, or site scope', function () {
    $region = F::region('AAA');
    $inside = F::active(null, ['region_id' => $region->id]);
    $outside = F::active();
    $regional = linker([['region', $region->id]]);
    $bySite = linker([['site', $outside->id]]);
    $none = projectOnlyManager();
    $project = ProjectFixtures::active();
    $directory = app(ProjectIntegrations::class)->siteDirectory();
    $link = fn ($actor, int $id) => app(LinkProjectSite::class)->handle($actor, $project->fresh(), $id, 'l-'.uniqid());

    expect(array_keys($directory->options(now(), $regional)))->toBe([$inside->id])->and(array_keys($directory->options(now(), $bySite)))->toBe([$outside->id])
        ->and(fn () => $link($regional, $outside->id))->toThrow(ValidationException::class)
        ->and(fn () => $link($bySite, $inside->id))->toThrow(ValidationException::class)
        ->and(fn () => $link($none, $inside->id))->toThrow(ValidationException::class)
        ->and($directory->options(now(), $none))->toBe([])
        ->and(ProjectSite::count())->toBe(0)
        ->and($link($regional, $inside->id)->site_id)->toBe($inside->id);

    // Scope proyek tidak boleh dipakai untuk menautkan site, walaupun proyeknya sendiri memakai site itu.
    $other = ProjectFixtures::active();
    $projectOnly = linker([['project', $project->id]]);
    expect($directory->canLink($projectOnly, $inside->id))->toBeFalse()
        ->and(fn () => app(LinkProjectSite::class)->handle($projectOnly, $other, $inside->id, 'l-p'))->toThrow(ValidationException::class);
});

it('enforces that a project link points to a real site', function () {
    $project = ProjectFixtures::active();

    expect(fn () => ProjectSite::create(['project_id' => $project->id, 'site_id' => 999999, 'is_active' => true]))->toThrow(QueryException::class);
});

it('shows a client to a regional user while one of its projects uses a site in that region', function () {
    $region = F::region('AAA');
    $elsewhere = F::region('BBB');
    $site = F::active(null, ['region_id' => $region->id]);
    $manager = linker([['company']]);
    $project = ProjectFixtures::active($manager);
    ProjectFixtures::active($manager);
    app(LinkProjectSite::class)->handle($manager, $project, $site->id, 'l1');
    $visible = fn (int $regionId) => app(ClientScope::class)->apply(Client::query(), O::user(['CLI.view'], [['region', $regionId]]), 'CLI.view')->pluck('id')->all();

    expect($visible($region->id))->toBe([$project->client_id])->and($visible($elsewhere->id))->toBe([])
        ->and($project->client->scopeAttributes()['region'])->toBe([$region->id]);

    app(UnlinkProjectSite::class)->handle($manager, $project, $site->id, 'u1');
    expect($visible($region->id))->toBe([]);
});

it('takes no new quota above zero for a linked site that is no longer active, also at approval time', function () {
    $manager = ProjectFixtures::manager();
    $project = ProjectFixtures::active($manager);
    $site = F::active();
    ProjectSite::create(['project_id' => $project->id, 'site_id' => $site->id, 'is_active' => true]);
    [$position, $other] = [ProjectFixtures::position('PA'), ProjectFixtures::position('PB')];
    $day = fn (int $plus) => BusinessDate::now()->addDays($plus)->toDateString();
    $save = fn (int $pos, int $quota, int $plus) => app(SaveQuota::class)->handle($manager, $project->fresh(), $pos, $site->id, $quota, $day($plus), null, 'q-'.uniqid());
    $submit = fn (ProjectQuota $row) => app(SubmitQuota::class)->handle($manager, $row->fresh(), 's-'.uniqid());
    $decide = fn ($request, string $decision) => app(ApprovalEngine::class)->decide($request, ProjectFixtures::reviewer(), $decision, 'Catatan', 'a-'.uniqid());

    $pending = $save($position, 3, 5);
    $request = $submit($pending);
    $draft = $save($other, 2, 5);
    app(DeactivateSite::class)->handle(F::manager(), $site, 'Tutup', 'd1');

    expect(fn () => $save($other, 4, 6))->toThrow(ValidationException::class, __('pro::pro.errors.site_inactive'))
        ->and(fn () => $submit($draft))->toThrow(ValidationException::class, __('pro::pro.errors.site_inactive'))
        ->and(fn () => $decide($request, 'approve'))->toThrow(ValidationException::class)
        ->and($pending->fresh()->status)->toBe('in_review');

    $decide($request, 'reject');
    $zero = $save($position, 0, 7);
    $decide($submit($zero), 'approve');
    expect($zero->fresh()->status)->toBe('active')->and($zero->fresh()->quota)->toBe(0);
});
