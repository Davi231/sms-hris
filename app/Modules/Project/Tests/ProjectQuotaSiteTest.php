<?php

use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Project\Actions\LinkProjectSite;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Project\Models\ProjectChange;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Project\QuotaReader;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as F;

/*
| PRO-002 kuota per posisi dan periode (disahkan lewat approval, bertanggal efektif) dan PRO-003 site proyek (banyak site, site dipakai bersama).
*/

beforeEach(fn () => F::boot());

describe('quota', function () {
    it('has no effect until approved, then reads the version in force on each date', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $position = F::position();
        $reader = app(QuotaReader::class);

        $row = app(SaveQuota::class)->handle($manager, $project, $position, null, 5, O::today(), 'Kebutuhan awal', 'q1');
        expect($row->status)->toBe('draft')->and($reader->quotaOn($project->id, $position, null, BusinessDate::now()))->toBeNull();

        $request = app(SubmitQuota::class)->handle($manager, $row, 's1');
        expect($request->transaction_type)->toBe('pro.quota');
        app(ApprovalEngine::class)->decide($request, F::reviewer(), 'approve', null, 'd1');
        F::quota($project, $position, 8, O::today(30));

        expect($reader->quotaOn($project->id, $position, null, BusinessDate::now())->quota)->toBe(5)->and($reader->quotaOn($project->id, $position, null, BusinessDate::now()->addDays(29))->quota)->toBe(5)
            ->and($reader->quotaOn($project->id, $position, null, BusinessDate::now()->addDays(30))->quota)->toBe(8)->and(ProjectQuota::where('status', 'active')->count())->toBe(2);
    });

    it('accepts zero (not the same as no quota)', function () {
        $project = F::active();
        $position = F::position();
        F::quota($project, $position, 0);

        expect(app(QuotaReader::class)->quotaOn($project->id, $position, null, BusinessDate::now())->quota)->toBe(0)->and(app(QuotaReader::class)->quotaOn($project->id, $position + 99, null, BusinessDate::now()))->toBeNull();
    });

    it('validates value, position, period, and same-date clashes', function () {
        $manager = F::manager();
        $project = F::active($manager, ['end_date' => O::today(60)]);
        $position = F::position();
        $save = fn (int $quota, string $from, ?int $pos = null) => app(SaveQuota::class)->handle($manager, $project, $pos ?? $position, null, $quota, $from, null, 'q-'.uniqid());

        expect(fn () => $save(-1, O::today()))->toThrow(ValidationException::class)
            ->and(fn () => $save(100001, O::today()))->toThrow(ValidationException::class)
            ->and(fn () => $save(1, O::today(-1)))->toThrow(ValidationException::class)
            ->and(fn () => $save(1, O::today(90)))->toThrow(ValidationException::class)
            ->and(fn () => $save(1, 'bukan'))->toThrow(ValidationException::class)
            ->and(fn () => $save(1, O::today(), 99999))->toThrow(ValidationException::class);

        F::quota($project, $position, 3, O::today(5));
        expect(fn () => $save(4, O::today(5)))->toThrow(ValidationException::class);
    });

    it('keeps one open version per position and freezes it while awaiting approval', function () {
        $manager = F::manager();
        $project = F::active($manager);
        $position = F::position();
        $save = fn (int $q) => app(SaveQuota::class)->handle($manager, $project, $position, null, $q, O::today(), null, 'q-'.uniqid());

        $first = $save(2);
        expect($save(3)->id)->toBe($first->id)->and(ProjectQuota::count())->toBe(1);
        app(SubmitQuota::class)->handle($manager, $first->fresh(), 's1');
        expect(fn () => $save(4))->toThrow(ValidationException::class);
    });

    it('needs PRO.manage on that project, and the submitter cannot approve', function () {
        $project = F::active();
        $position = F::position();

        expect(fn () => app(SaveQuota::class)->handle(O::user(['PRO.view']), $project, $position, null, 1, O::today(), null, 'q1'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveQuota::class)->handle(F::manager([['project', $project->id + 9]]), $project, $position, null, 1, O::today(), null, 'q2'))->toThrow(AuthorizationException::class);

        $both = O::user(['PRO.view', 'PRO.manage', 'PRO.review']);
        $row = app(SaveQuota::class)->handle($both, $project, $position, null, 1, O::today(), null, 'q3');
        $request = app(SubmitQuota::class)->handle($both, $row, 's1');
        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class);
    });

    it('can be approved while the project itself awaits activation, but not once it is closing', function () {
        $manager = F::manager();
        $project = F::draft($manager);
        $position = F::position();
        $row = app(SaveQuota::class)->handle($manager, $project, $position, null, 2, O::today(), null, 'q1');
        $request = app(SubmitQuota::class)->handle($manager, $row, 's1');
        $project->update(['status' => 'in_review']);
        app(ApprovalEngine::class)->decide($request, F::reviewer(), 'approve', null, 'd1');
        expect($row->fresh()->status)->toBe('active');

        $project->update(['status' => 'active']);
        $next = app(SaveQuota::class)->handle($manager, $project->fresh(), $position, null, 4, O::today(7), null, 'q2');
        $second = app(SubmitQuota::class)->handle($manager, $next, 's2');
        $project->update(['status' => 'closing']);
        expect(fn () => app(ApprovalEngine::class)->decide($second, F::reviewer(), 'approve', null, 'd2'))->toThrow(ValidationException::class)->and($next->fresh()->status)->toBe('in_review');
    });

    it('stops ORG from deactivating a position that an open project quota uses', function () {
        $project = F::active();
        $position = OrgPosition::find(F::position());
        F::quota($project, $position->id, 2);
        $hr = O::hr();
        $unit = $position->versions()->first()->unit_id;

        expect(fn () => O::positionDraft($hr, ['name' => 'x', 'unit_id' => $unit, 'is_active' => false, 'effective_from' => O::today(1)], $position))->toThrow(ValidationException::class);

        $project->update(['status' => 'closed']);
        expect(O::positionDraft($hr, ['name' => 'x', 'unit_id' => $unit, 'is_active' => false, 'effective_from' => O::today(1)], $position)->status)->toBe('draft');
    });
});

describe('sites', function () {
    it('cannot link anything while the Site module is not there', function () {
        app()->instance(ProjectIntegrations::class, new ProjectIntegrations);

        expect(fn () => app(LinkProjectSite::class)->handle(F::manager(), F::active(), 1, 'l1'))->toThrow(ValidationException::class)->and(ProjectSite::count())->toBe(0);
    });

    it('links several sites to one project and one site to several projects, each explicitly', function () {
        F::sites([1 => ['name' => 'Gedung A'], 2 => ['name' => 'Gedung B']]);
        $manager = F::manager();
        $a = F::active($manager);
        $b = F::active($manager);
        $link = fn ($p, int $s) => app(LinkProjectSite::class)->handle($manager, $p, $s, 'l-'.uniqid());

        $link($a, 1);
        $link($a, 2);
        $link($b, 1);

        expect(ProjectSite::where('project_id', $a->id)->count())->toBe(2)->and(ProjectSite::where('site_id', 1)->count())->toBe(2)
            ->and(fn () => $link($a, 1))->toThrow(ValidationException::class)
            ->and(ProjectChange::where('project_id', $a->id)->where('kind', 'site')->count())->toBe(2);
    });

    it('refuses unknown or inactive sites, locked projects, and users without the permission', function () {
        F::sites([1 => ['name' => 'Gedung A'], 3 => ['name' => 'Nonaktif', 'active' => false]]);
        $manager = F::manager();
        $project = F::active($manager);
        $link = fn (int $s, $actor = null) => app(LinkProjectSite::class)->handle($actor ?? $manager, $project->fresh(), $s, 'l-'.uniqid());

        expect(fn () => $link(99))->toThrow(ValidationException::class)->and(fn () => $link(3))->toThrow(ValidationException::class)
            ->and(fn () => $link(1, O::user(['PRO.view'])))->toThrow(AuthorizationException::class)
            ->and(fn () => $link(1, F::manager([['project', $project->id + 9]])))->toThrow(AuthorizationException::class);
        $project->update(['status' => 'closing']);
        expect(fn () => $link(1))->toThrow(ValidationException::class);
    });

    it('unlinks by deactivating the link (history kept), can relink, and refuses while a quota uses the site', function () {
        F::sites([1 => ['name' => 'Gedung A']]);
        $manager = F::manager();
        $project = F::active($manager);
        $position = F::position();
        app(LinkProjectSite::class)->handle($manager, $project, 1, 'l1');

        $off = app(UnlinkProjectSite::class)->handle($manager, $project, 1, 'u1');
        expect($off->is_active)->toBeFalse()->and($off->unlinked_at)->not->toBeNull()->and(ProjectSite::count())->toBe(1)
            ->and(fn () => app(UnlinkProjectSite::class)->handle($manager, $project, 1, 'u2'))->toThrow(ValidationException::class);

        app(LinkProjectSite::class)->handle($manager, $project, 1, 'l2');
        expect(ProjectSite::sole()->is_active)->toBeTrue();
        F::quota($project, $position, 2, null, 1);
        expect(fn () => app(UnlinkProjectSite::class)->handle($manager, $project, 1, 'u3'))->toThrow(ValidationException::class);
    });

    it('allows a site quota only for a site linked to the project, and never mixed with a project-wide quota for the same position', function () {
        F::sites([1 => ['name' => 'Gedung A']]);
        $manager = F::manager();
        $project = F::active($manager);
        $position = F::position();

        expect(fn () => app(SaveQuota::class)->handle($manager, $project, $position, 1, 2, O::today(), null, 'q1'))->toThrow(ValidationException::class);
        app(LinkProjectSite::class)->handle($manager, $project, 1, 'l1');
        F::quota($project, $position, 2, null, 1);
        // Keputusan pemilik proyek 2026-11-26: tidak dicampur untuk jabatan yang sama; jabatan lain bebas.
        expect(fn () => F::quota($project, $position, 7))->toThrow(ValidationException::class);
        $other = F::position('LAIN');
        F::quota($project, $other, 7);

        $reader = app(QuotaReader::class);
        expect($reader->quotaOn($project->id, $position, 1, BusinessDate::now())->quota)->toBe(2)->and($reader->quotaOn($project->id, $other, null, BusinessDate::now())->quota)->toBe(7)->and($reader->linesOn($project->id, BusinessDate::now()))->toHaveCount(2);
    });
});
