<?php

use App\Models\User;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Assignment\PlacementCheck;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Project\Models\ProjectSite;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as F;
use Tests\Support\EmployeeFixtures;
use Tests\Support\SiteFixtures;

/*
| ASN-001 penempatan (employee, proyek, site, jabatan, supervisor, periode; lokasi alternatif per penempatan = SITE-003) dan ASN-003 konflik.
| Status Planned/Active/Ended dihitung dari tanggal menurut zona site.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, list<string>> galat validasi dari percobaan penempatan */
function placementErrors(Closure $attempt): array
{
    try {
        $attempt();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

function parameter(string $key, mixed $value): void
{
    SystemParameter::create(['key' => $key, 'version' => 1, 'value' => $value, 'effective_from' => '2026-01-01', 'status' => 'approved']);
}

describe('placement', function () {
    it('links employee, project, site, position, supervisor, and period, and records it', function () {
        $slot = F::slot();
        $employee = F::employee();
        $boss = User::factory()->create();

        $row = F::place($employee, $slot, ['supervisor_user_id' => $boss->id, 'location_mode' => 'mobile', 'reason' => 'Kebutuhan awal']);

        expect($row->employee_id)->toBe($employee->id)->and($row->project_id)->toBe($slot['project']->id)->and($row->site_id)->toBe($slot['site']->id)
            ->and($row->position_id)->toBe($slot['position'])->and($row->supervisor_user_id)->toBe($boss->id)->and($row->location_mode)->toBe('mobile')
            ->and($row->start_date->toDateString())->toBe('2026-11-02')->and($row->end_date->toDateString())->toBe('2027-01-31')->and($row->statusOn())->toBe('active')
            ->and(AssignmentChange::where('assignment_id', $row->id)->sole()->kind)->toBe('created')->and(AuditLog::where('action', 'assignment.created')->count())->toBe(1);
    });

    it('runs once per idempotency key', function () {
        $actor = F::manager();
        $data = F::data(F::slot(), F::employee());

        app(PlaceEmployee::class)->handle($actor, $data, 'same');
        expect(app(PlaceEmployee::class)->handle($actor, $data, 'same'))->toBeNull()->and(Assignment::count())->toBe(1);
    });

    it('derives the status from the dates in the site time zone', function () {
        Carbon::setTestNow('2026-11-10 16:30:00'); // 23:30 WIB tanggal 10, sudah tanggal 11 di WIT
        $west = F::place(null, F::slot(), ['start_date' => '2026-11-11']);
        $east = F::place(null, F::slot([], ['timezone' => 'Asia/Jayapura']), ['start_date' => '2026-11-11']);

        expect($west->statusOn())->toBe('planned')->and($east->statusOn())->toBe('active')
            ->and(Assignment::query()->withStatus('planned')->pluck('id')->all())->toBe([$west->id])
            ->and(Assignment::query()->withStatus('active')->pluck('id')->all())->toBe([$east->id])
            ->and(Assignment::query()->withStatus('ended')->count())->toBe(0);

        Carbon::setTestNow('2027-03-01 03:00:00');
        expect($west->fresh()->statusOn())->toBe('ended')->and(Assignment::query()->withStatus('ended')->count())->toBe(2);
    });

    it('refuses invalid placements', function (Closure $arrange, string $field) {
        $slot = F::slot(['start_date' => '2026-11-02', 'end_date' => '2027-06-30']);
        $employee = F::employee();
        $override = $arrange($slot, $employee);

        $errors = placementErrors(fn () => F::place($employee->fresh(), $slot, $override));

        expect(array_keys($errors))->toContain($field)->and(Assignment::count())->toBe(0);
    })->with([
        'draft employee' => [fn ($slot, $e) => ['employee_id' => EmployeeFixtures::draft()->id], 'employee_id'],
        'unknown employee' => [fn () => ['employee_id' => 999999], 'employee_id'],
        'project closing' => [function ($slot) {
            $slot['project']->update(['status' => 'closing']);

            return [];
        }, 'project'],
        'start before project' => [fn ($slot) => tap(['start_date' => '2026-12-01'], fn () => $slot['project']->update(['start_date' => '2027-01-01'])), 'project'],
        'end after project' => [fn () => ['end_date' => '2027-07-01'], 'end_date'],
        'end before start' => [fn () => ['start_date' => '2026-12-10', 'end_date' => '2026-12-09'], 'end_date'],
        'end missing' => [fn () => ['end_date' => ''], 'end_date'],
        'nonsense date' => [fn () => ['start_date' => 'besok'], 'start_date'],
        'backdated start' => [fn () => ['start_date' => '2026-11-01'], 'start_date'],
        'site not linked' => [fn () => ['site_id' => SiteFixtures::active()->id], 'site_id'],
        'site unlinked' => [function ($slot) {
            ProjectSite::query()->update(['is_active' => false]);

            return [];
        }, 'site_id'],
        'site inactive' => [function ($slot) {
            $slot['site']->update(['status' => 'inactive']);

            return [];
        }, 'site_id'],
        'inactive position' => [function ($slot) {
            OrgPositionVersion::query()->where('position_id', $slot['position'])->update(['is_active' => false]);

            return [];
        }, 'position_id'],
        'inactive supervisor' => [fn () => ['supervisor_user_id' => User::factory()->create(['status' => 'inactive'])->id], 'supervisor_user_id'],
        'supervising themself' => [function ($slot, $employee) {
            $account = User::factory()->create();
            $employee->update(['user_id' => $account->id]);

            return ['supervisor_user_id' => $account->id];
        }, 'supervisor_user_id'],
        'unknown location mode' => [fn () => ['location_mode' => 'bebas'], 'location_mode'],
    ]);

    it('allows a backdated start only as far as the parameter says', function () {
        $slot = F::slot(['start_date' => '2026-11-02']);
        $slot['project']->update(['start_date' => '2026-01-01']);
        parameter('asn.backdate_max_days', 30);

        expect(F::place(null, $slot, ['start_date' => '2026-10-03'])->start_date->toDateString())->toBe('2026-10-03')
            ->and(array_keys(placementErrors(fn () => F::place(null, $slot, ['start_date' => '2026-10-02']))))->toContain('start_date');
    });
});

describe('conflicts', function () {
    it('refuses overlapping periods and allows adjacent ones', function (string $start, string $end, bool $allowed) {
        $employee = F::employee();
        F::place($employee, F::slot(), ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);

        $errors = placementErrors(fn () => F::place($employee, F::slot(), ['start_date' => $start, 'end_date' => $end]));

        expect($errors === [])->toBe($allowed)->and(Assignment::count())->toBe($allowed ? 2 : 1);
    })->with([
        'same period' => ['2026-12-01', '2026-12-31', false],
        'overlaps the start' => ['2026-11-15', '2026-12-01', false],
        'overlaps the end' => ['2026-12-31', '2027-01-15', false],
        'inside' => ['2026-12-10', '2026-12-12', false],
        'around' => ['2026-11-15', '2027-01-15', false],
        'ends the day before' => ['2026-11-15', '2026-11-30', true],
        'starts the day after' => ['2027-01-01', '2027-01-15', true],
    ]);

    it('ignores cancelled placements', function () {
        $employee = F::employee();
        F::place($employee)->update(['cancelled_at' => now()]);

        expect(F::place($employee)->statusOn())->toBe('active')->and(Assignment::count())->toBe(2);
    });

    it('with multi-assignment allowed, still refuses the same project, site, and position twice', function () {
        parameter('asn.allow_multi_assignment', true);
        $employee = F::employee();
        $slot = F::slot();
        F::place($employee, $slot);

        expect(F::place($employee, F::slot())->exists)->toBeTrue()
            ->and(array_keys(placementErrors(fn () => F::place($employee, $slot))))->toContain('start_date');
    });

    it('names the conflicting project only to someone who may see it', function () {
        $employee = F::employee();
        $secret = F::slot(['name' => 'Proyek Rahasia'], ['name' => 'Gedung Rahasia']);
        F::place($employee, $secret);
        $mine = F::slot();
        $scoped = F::manager([['project', $mine['project']->id]]);
        $wide = F::manager();
        $check = fn (User $actor) => implode(' ', app(PlacementCheck::class)->conflicts($actor, F::data($mine, $employee))['start_date'] ?? []);

        expect($check($scoped))->not->toBe('')->not->toContain('Proyek Rahasia')->not->toContain('Gedung Rahasia')->toContain('2 Nov 2026')
            ->and($check($wide))->toContain('Proyek Rahasia')->toContain('Gedung Rahasia');
    });

    it('previews conflicts without saving anything', function () {
        $employee = F::employee();
        $actor = F::manager();

        expect(app(PlacementCheck::class)->conflicts($actor, F::data(F::slot(), $employee)))->toBe([])->and(Assignment::count())->toBe(0);

        F::place($employee);
        expect(app(PlacementCheck::class)->conflicts($actor, F::data(F::slot(), $employee)))->toHaveKey('start_date')->and(Assignment::count())->toBe(1);
    });
});
