<?php

use App\Models\User;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Site\Actions\SaveRegion;
use App\Modules\Site\Actions\SaveSite;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteChange;
use App\Modules\Site\SiteAccess;
use App\Modules\Site\SiteScope;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProjectFixtures;
use Tests\Support\SiteFixtures as F;

/*
| SITE-001 master site (alamat, zona waktu, PIC), master wilayah, dan akses menurut scope.
| Scope proyek: boleh melihat site yang tertaut; boleh mengubah hanya bila SEMUA proyek pemakainya ada dalam scope itu.
*/

beforeEach(fn () => F::boot());

describe('region', function () {
    it('creates, renames, and deactivates a region; code is unique and fixed', function () {
        $actor = F::manager();
        $region = F::region('jkt', ['name' => 'Jakarta']);

        expect($region->code)->toBe('JKT')->and($region->is_active)->toBeTrue()
            ->and(fn () => F::region('JKT'))->toThrow(ValidationException::class)
            ->and(fn () => F::region('X Y'))->toThrow(ValidationException::class);

        $updated = app(SaveRegion::class)->handle($actor, $region, ['code' => 'LAIN', 'name' => 'Jabodetabek', 'is_active' => false], 'r2');
        expect($updated->code)->toBe('JKT')->and($updated->name)->toBe('Jabodetabek')->and($updated->is_active)->toBeFalse()->and(Region::count())->toBe(1);
    });

    it('is managed only with SITE.manage at company scope', function () {
        $region = F::region('JKT');

        foreach ([F::viewer(), F::manager([['region', $region->id]]), F::manager([['site', 1]])] as $actor) {
            expect(fn () => app(SaveRegion::class)->handle($actor, null, ['code' => 'BDG', 'name' => 'Bandung'], 'r-'.uniqid()))->toThrow(AuthorizationException::class);
        }

        expect(Region::count())->toBe(1);
    });
});

describe('site profile', function () {
    it('creates a draft with address, timezone, and PIC, and records it', function () {
        $pic = User::factory()->create();
        $site = F::draft(null, ['code' => 'hq-01', 'name' => 'Kantor Pusat', 'timezone' => 'Asia/Makassar', 'pic_user_id' => $pic->id]);

        expect($site->code)->toBe('HQ-01')->and($site->status)->toBe('draft')->and($site->timezone)->toBe('Asia/Makassar')->and($site->pic->is($pic))->toBeTrue()
            ->and(SiteChange::where('site_id', $site->id)->where('kind', 'status')->count())->toBe(1)
            ->and(AuditLog::where('action', 'site.created')->count())->toBe(1);
    });

    it('runs once per idempotency key', function () {
        $actor = F::manager();
        $data = F::data(['code' => 'SEKALI']);

        app(SaveSite::class)->handle($actor, null, $data, 'same');
        expect(app(SaveSite::class)->handle($actor, null, $data, 'same'))->toBeNull()->and(Site::count())->toBe(1);
    });

    it('rejects bad input', function (array $override, string $field) {
        F::draft(null, ['code' => 'DOBEL']);
        $inactiveUser = User::factory()->create(['status' => 'inactive']);
        $off = F::region('MATI', ['is_active' => false]);
        $override = array_map(fn ($v) => match ($v) {
            ':inactive-user' => $inactiveUser->id, ':inactive-region' => $off->id, default => $v,
        }, $override);

        try {
            F::draft(null, $override);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            expect(array_keys($e->errors()))->toContain($field);
        }

        expect(Site::count())->toBe(1);
    })->with([
        'duplicate code' => [['code' => 'dobel'], 'code'],
        'code with space' => [['code' => 'A B'], 'code'],
        'empty name' => [['name' => '  '], 'name'],
        'empty address' => [['address' => ''], 'address'],
        'foreign timezone' => [['timezone' => 'Europe/London'], 'timezone'],
        'inactive PIC' => [['pic_user_id' => ':inactive-user'], 'pic_user_id'],
        'unknown region' => [['region_id' => 999], 'region_id'],
        'inactive region' => [['region_id' => ':inactive-region'], 'region_id'],
    ]);

    it('edits a draft freely except the code', function () {
        $actor = F::manager();
        $site = F::draft($actor, ['code' => 'TETAP']);

        $saved = app(SaveSite::class)->handle($actor, $site, ['code' => 'BARU', 'name' => 'Nama Baru', 'timezone' => 'Asia/Jayapura'], 'u1');

        expect($saved->code)->toBe('TETAP')->and($saved->name)->toBe('Nama Baru')->and($saved->timezone)->toBe('Asia/Jayapura')
            ->and(SiteChange::where('site_id', $site->id)->where('kind', 'profile')->sole()->summary['name']['after'])->toBe('Nama Baru');
    });

    it('locks the timezone and keeps the PIC once active, and keeps address history', function () {
        $actor = F::manager();
        $site = F::active($actor, ['address' => 'Alamat Lama']);
        $save = fn (array $data) => app(SaveSite::class)->handle($actor, $site->fresh(), $data, 'u-'.uniqid());

        expect(fn () => $save(['timezone' => 'Asia/Jayapura']))->toThrow(ValidationException::class)
            ->and(fn () => $save(['pic_user_id' => null]))->toThrow(ValidationException::class);

        $save(['address' => 'Alamat Baru', 'timezone' => 'Asia/Jakarta']);
        $change = SiteChange::where('site_id', $site->id)->where('kind', 'profile')->sole();
        expect($site->fresh()->address)->toBe('Alamat Baru')->and($change->summary['address'])->toBe(['before' => 'Alamat Lama', 'after' => 'Alamat Baru']);
    });

    it('does not allow editing an inactive site', function () {
        $actor = F::manager();
        $site = F::active($actor);
        $site->update(['status' => 'inactive']);

        expect(fn () => app(SaveSite::class)->handle($actor, $site->fresh(), ['name' => 'x'], 'u1'))->toThrow(ValidationException::class);
    });
});

describe('access', function () {
    it('creates a site only with company scope or scope on the chosen region', function () {
        $a = F::region('AAA');
        $b = F::region('BBB');
        $regional = F::manager([['region', $a->id]]);

        expect(F::draft($regional, ['region_id' => $a->id])->region_id)->toBe($a->id);

        foreach ([[$regional, ['region_id' => $b->id]], [$regional, []], [F::manager([['project', 1]]), []], [F::manager([['site', 1]]), []], [F::viewer(), []]] as [$actor, $data]) {
            expect(fn () => F::draft($actor, $data))->toThrow(AuthorizationException::class);
        }
    });

    it('does not let a regional or site manager move a site outside their region', function () {
        $a = F::region('AAA');
        $b = F::region('BBB');
        $site = F::draft(null, ['region_id' => $a->id]);
        $move = fn (User $actor, ?int $region) => app(SaveSite::class)->handle($actor, $site->fresh(), ['region_id' => $region], 'm-'.uniqid());

        foreach ([F::manager([['region', $a->id]]), F::manager([['site', $site->id]])] as $actor) {
            expect(fn () => $move($actor, $b->id))->toThrow(AuthorizationException::class)->and(fn () => $move($actor, null))->toThrow(AuthorizationException::class);
        }

        expect($move(F::manager([['region', $a->id], ['region', $b->id]]), $b->id)->region_id)->toBe($b->id);
    });

    it('keeps the audit trail of a refused region move', function () {
        $a = F::region('AAA');
        $b = F::region('BBB');
        $site = F::draft(null, ['region_id' => $a->id]);

        expect(fn () => app(SaveSite::class)->handle(F::manager([['region', $a->id]]), $site, ['region_id' => $b->id], 'm1'))->toThrow(AuthorizationException::class)
            ->and(AuditLog::where('action', 'access.denied')->count())->toBe(1);
    });

    it('limits the list by company, region, site, and linked project scope', function () {
        $region = F::region('AAA');
        $inRegion = F::draft(null, ['region_id' => $region->id]);
        $assigned = F::draft();
        $linked = F::draft();
        $unlinked = F::draft();
        $project = ProjectFixtures::active();
        ProjectSite::create(['project_id' => $project->id, 'site_id' => $linked->id, 'is_active' => true]);
        ProjectSite::create(['project_id' => $project->id, 'site_id' => $unlinked->id, 'is_active' => false]);
        $list = fn (array $scopes) => app(SiteScope::class)->apply(Site::query(), F::viewer($scopes), 'SITE.view')->orderBy('id')->pluck('id')->all();

        expect($list([['company']]))->toHaveCount(4)
            ->and($list([['region', $region->id]]))->toBe([$inRegion->id])
            ->and($list([['site', $assigned->id]]))->toBe([$assigned->id])
            ->and($list([['project', $project->id]]))->toBe([$linked->id])
            ->and($list([['unit', 1]]))->toBe([]);
    });

    it('lets a project scope change a site only when every project using it is in that scope', function () {
        $mine = ProjectFixtures::active();
        $other = ProjectFixtures::active();
        $own = F::draft(null, ['name' => 'Milik Sendiri']);
        $shared = F::draft(null, ['name' => 'Dipakai Bersama']);
        ProjectSite::create(['project_id' => $mine->id, 'site_id' => $own->id, 'is_active' => true]);
        ProjectSite::create(['project_id' => $mine->id, 'site_id' => $shared->id, 'is_active' => true]);
        ProjectSite::create(['project_id' => $other->id, 'site_id' => $shared->id, 'is_active' => true]);
        $manager = F::manager([['project', $mine->id]]);
        $access = app(SiteAccess::class);
        $save = fn (Site $site) => app(SaveSite::class)->handle($manager, $site, ['name' => 'Diubah'], 'p-'.uniqid());

        expect(Gate::forUser($manager)->allows('SITE.view', $access->subject($manager, $shared, 'SITE.view')))->toBeTrue()
            ->and($save($own)->name)->toBe('Diubah')
            ->and(fn () => $save($shared))->toThrow(AuthorizationException::class)
            ->and($shared->fresh()->name)->toBe('Dipakai Bersama');

        $both = F::manager([['project', $mine->id], ['project', $other->id]]);
        expect(app(SaveSite::class)->handle($both, $shared, ['name' => 'Oleh Keduanya'], 'p-both')->name)->toBe('Oleh Keduanya');
    });

    it('gives no project access through the bare model (default deny)', function () {
        $project = ProjectFixtures::active();
        $site = F::draft();
        ProjectSite::create(['project_id' => $project->id, 'site_id' => $site->id, 'is_active' => true]);

        expect(Gate::forUser(F::viewer([['project', $project->id]]))->allows('SITE.view', $site))->toBeFalse();
    });
});
