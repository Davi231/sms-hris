<?php

use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Assignment\AssignmentAccess;
use App\Modules\Assignment\AssignmentScope;
use App\Modules\Assignment\EmployeeLookup;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as F;
use Tests\Support\EmployeeFixtures;
use Tests\Support\SiteFixtures;

/*
| Akses ASN: scope proyek/site/wilayah untuk lihat dan kelola; scope unit hanya melihat. Mutasi dan pembatalan butuh hak atas asal DAN tujuan.
| Karyawan dicari lewat nomor persis, dibatasi dan diaudit.
*/

beforeEach(fn () => F::boot());

it('limits the list by company, project, site, region, and the employee unit', function () {
    $region = SiteFixtures::region('AAA');
    $a = F::slot([], ['region_id' => $region->id]);
    $employee = F::employee();
    $first = F::place($employee, $a);
    $second = F::place();
    $unit = $employee->currentEmployment()->unit_id;
    $list = fn (array $scopes) => app(AssignmentScope::class)->apply(Assignment::query(), F::viewer($scopes), 'ASN.view')->orderBy('id')->pluck('id')->all();

    expect($list([['company']]))->toBe([$first->id, $second->id])
        ->and($list([['project', $a['project']->id]]))->toBe([$first->id])
        ->and($list([['site', $second->site_id]]))->toBe([$second->id])
        ->and($list([['region', $region->id]]))->toBe([$first->id])
        ->and($list([['unit', $unit]]))->toBe([$first->id])
        ->and($list([['own']]))->toBe([]);
});

it('lets a unit scope view but never manage', function () {
    $employee = F::employee();
    $slot = F::slot();
    $row = F::place($employee, $slot);
    $unitManager = F::manager([['unit', $employee->currentEmployment()->unit_id]]);
    $access = app(AssignmentAccess::class);

    expect(Gate::forUser($unitManager)->allows('ASN.view', $access->subject($row, 'ASN.view')))->toBeTrue()
        ->and(Gate::forUser($unitManager)->allows('ASN.manage', $access->subject($row, 'ASN.manage')))->toBeFalse()
        ->and(Gate::forUser($unitManager)->allows('ASN.view', $row))->toBeFalse()
        ->and(fn () => F::place($employee, $slot, ['start_date' => F::day(200), 'end_date' => F::day(210)], $unitManager))->toThrow(AuthorizationException::class);
});

it('places only within the manager project, site, or region', function (string $type) {
    $region = SiteFixtures::region('AAA');
    $mine = F::slot([], ['region_id' => $region->id]);
    $other = F::slot();
    $ref = ['project' => $mine['project']->id, 'site' => $mine['site']->id, 'region' => $region->id][$type];
    $actor = F::manager([[$type, $ref]]);

    expect(F::place(null, $mine, [], $actor)->exists)->toBeTrue()
        ->and(fn () => F::place(null, $other, [], $actor))->toThrow(AuthorizationException::class)
        ->and(fn () => F::place(null, $mine, [], F::viewer()))->toThrow(AuthorizationException::class);
})->with(['project', 'site', 'region']);

it('needs rights on both the source and the destination to mutate', function () {
    $from = F::slot();
    $to = F::slot();
    $row = F::place(null, $from);
    $source = F::manager([['project', $from['project']->id]]);
    $destination = F::manager([['project', $to['project']->id]]);
    $both = F::manager([['project', $from['project']->id], ['project', $to['project']->id]]);
    $attempt = fn ($actor) => app(MutateAssignment::class)->handle($actor, $row->fresh(), F::data($to, null, ['start_date' => F::day(10), 'reason' => 'x']), 'm-'.uniqid());

    expect(fn () => $attempt($source))->toThrow(AuthorizationException::class)->and(fn () => $attempt($destination))->toThrow(AuthorizationException::class)
        ->and(Assignment::count())->toBe(1)->and($row->fresh()->end_date->toDateString())->toBe(F::day(90));

    $new = $attempt($both);
    expect(fn () => app(CancelAssignment::class)->handle($destination, $new, 'x', 'c1'))->toThrow(AuthorizationException::class)
        ->and(app(CancelAssignment::class)->handle($both, $new, 'x', 'c2')->statusOn())->toBe('cancelled');
});

it('refuses changes from outside the scope and records the refusal', function () {
    $row = F::place(null, null, ['start_date' => F::day(5)]);
    $outsider = F::manager([['project', $row->project_id + 99]]);

    expect(fn () => app(ChangeAssignmentEnd::class)->handle($outsider, $row, F::day(30), 'x', 'e1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CancelAssignment::class)->handle($outsider, $row, 'x', 'c1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PlaceEmployee::class)->handle($outsider, F::data(F::slot(), F::employee()), 'p1'))->toThrow(AuthorizationException::class)
        ->and(AuditLog::where('action', 'access.denied')->count())->toBe(3)->and($row->fresh()->cancelled_at)->toBeNull();
});

describe('employee lookup', function () {
    it('finds an active employee only by the exact number, and audits every lookup', function () {
        $employee = F::employee();
        $draft = EmployeeFixtures::draft();
        $actor = F::manager();
        $lookup = app(EmployeeLookup::class);

        expect($lookup->find($actor, ' '.strtolower($employee->employee_number).' ')->id)->toBe($employee->id);

        foreach ([substr($employee->employee_number, 0, -1), '%', '', $draft->employee_number, $employee->full_name] as $term) {
            expect(fn () => $lookup->find($actor, $term))->toThrow(ValidationException::class);
        }

        expect(AuditLog::where('action', 'assignment.employee.looked_up')->count())->toBe(6);
    });

    it('is only for people who may place', function () {
        expect(fn () => app(EmployeeLookup::class)->find(F::viewer(), F::employee()->employee_number))->toThrow(AuthorizationException::class);
    });

    it('slows down repeated lookups', function () {
        SystemParameter::create(['key' => 'asn.lookup_per_minute', 'version' => 1, 'value' => 2, 'effective_from' => '2020-01-01', 'status' => 'approved']);
        $employee = F::employee();
        $actor = F::manager();
        $find = fn () => app(EmployeeLookup::class)->find($actor, $employee->employee_number);

        $find();
        $find();
        expect($find)->toThrow(ValidationException::class)->and(app(EmployeeLookup::class)->find(F::manager(), $employee->employee_number)->id)->toBe($employee->id);
    });
});
