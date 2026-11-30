<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\ProjectGate;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFixtures;
use Tests\Support\ManpowerFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures as P;

/*
| "Hari ini" untuk data tingkat perusahaan = tanggal WIB (keputusan pemilik proyek 2026-11-26), sementara waktu absolut tetap disimpan UTC.
| Kasus tepi: pukul 01.00 WIB tanggal 1 Desember (UTC masih 30 November).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-20 03:00:00');
    ManpowerFixtures::boot();
});

afterEach(fn () => Carbon::setTestNow());

function pastMidnightInJakarta(): void
{
    Carbon::setTestNow('2026-11-30 18:00:00'); // 2026-12-01 01:00 WIB
}

it('reads today in Asia/Jakarta while timestamps stay absolute', function () {
    pastMidnightInJakarta();

    expect(BusinessDate::today())->toBe('2026-12-01')->and(BusinessDate::now()->toDateString())->toBe('2026-12-01')->and(BusinessDate::now()->format('H:i'))->toBe('00:00')
        ->and(now()->getTimezone()->getName())->toBe('UTC')->and(now()->toDateTimeString())->toBe('2026-11-30 18:00:00');
});

it('refuses yesterday and accepts today for dated company data', function () {
    $project = P::active();
    $position = P::position();
    $employee = EmployeeFixtures::active();
    [$unit, $job] = EmployeeFixtures::org('BARU');
    pastMidnightInJakarta();
    $quota = fn (string $from) => app(SaveQuota::class)->handle(P::manager(), $project, $position, null, 1, $from, null, 'q-'.uniqid());
    $employment = fn (string $from) => app(ChangeEmployment::class)->handle(EmployeeFixtures::hr(), $employee, $unit, $job, $from, null, 'e-'.uniqid());

    expect(fn () => $quota('2026-11-30'))->toThrow(ValidationException::class)->and($quota('2026-12-01')->effective_from->toDateString())->toBe('2026-12-01')
        ->and(fn () => $employment('2026-11-30'))->toThrow(ValidationException::class)->and($employment('2026-12-01')->effective_from->toDateString())->toBe('2026-12-01')
        ->and(fn () => O::unitDraft(O::hr(), ['code' => 'X1', 'name' => 'x', 'effective_from' => '2026-11-30']))->toThrow(ValidationException::class);
});

it('lets effective-dated access, parameters, and project periods start at midnight Jakarta time', function () {
    $user = O::user(['PRO.view']);
    RoleAssignment::query()->where('user_id', $user->id)->update(['effective_from' => '2026-12-01']);
    SystemParameter::create(['key' => 'org.max_depth', 'version' => 1, 'value' => 3, 'effective_from' => '2026-12-01', 'status' => 'approved']);
    $project = P::active(null, ['start_date' => '2026-12-01', 'end_date' => '2027-12-01']);

    expect(Gate::forUser($user)->allows('PRO.view'))->toBeFalse()->and(app(Parameters::class)->get('org.max_depth'))->not->toBe(3)
        ->and(fn () => app(ProjectGate::class)->assertCanReceiveAssignments($project))->toThrow(ValidationException::class);

    pastMidnightInJakarta();
    app(AccessEvaluator::class)->flush();

    expect(Gate::forUser($user)->allows('PRO.view'))->toBeTrue()->and(app(Parameters::class)->get('org.max_depth'))->toBe(3)
        ->and(app(ProjectGate::class)->assertCanReceiveAssignments($project)->id)->toBe($project->id);
});

it('shows fulfillment for the Jakarta date by default', function () {
    $slot = ManpowerFixtures::slot(null);
    P::quota($slot['project'], $slot['position'], 7, '2026-12-01', $slot['site']->id);
    pastMidnightInJakarta();

    $this->actingAs(ManpowerFixtures::viewer())->get(route('man.index'))->assertOk()->assertSee('>7</td>', false);
    expect(ManpowerRequest::count())->toBe(0);
});
