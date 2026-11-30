<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Actions\ActivateEmployee;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Employee\EmployeeReferences;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/*
| EMP-002: ID unik seumur hidup, profil, NIK terenkripsi dan unik, WF Draft -> Validated -> Active -> Inactive, hubungan kerja bertanggal efektif.
*/

beforeEach(fn () => F::boot());

describe('create', function () {
    it('creates a draft with a unique number, an initial employment, and an encrypted NIK', function () {
        $nik = F::nik();
        $employee = F::draft(null, ['nik' => $nik, 'full_name' => 'Budi Santoso']);
        $second = F::draft();

        expect($employee->status)->toBe('draft')->and($employee->employee_number)->toBe('EMP-000001')->and($second->employee_number)->toBe('EMP-000002')
            ->and($employee->employments)->toHaveCount(1)->and($employee->nik_masked)->toBe(substr($nik, 0, 4).'••••••••'.substr($nik, -4));
        $raw = DB::table('employees')->where('id', $employee->id)->first();
        expect($raw->nik_enc)->not->toContain($nik)->and($raw->nik_hash)->toHaveLength(64)->and($raw->nik_hash)->not->toContain($nik);
        expect(array_keys($employee->toArray()))->not->toContain('nik_enc')->and(array_keys($employee->toArray()))->not->toContain('nik_hash');
        $entry = AuditLog::where('action', 'employee.created')->latest('id')->first();
        expect($entry->critical)->toBeTrue()->and(json_encode($entry->metadata))->not->toContain($nik);
    });

    it('takes the number format from the CFG parameters', function () {
        SystemParameter::create(['key' => 'emp.number_prefix', 'value' => 'sms', 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        SystemParameter::create(['key' => 'emp.number_digits', 'value' => 4, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);

        expect(F::draft()->employee_number)->toBe('SMS-0001');
    });

    it('rejects bad data', function (array $data) {
        expect(fn () => F::draft(null, $data))->toThrow(ValidationException::class)->and(Employee::count())->toBe(0);
    })->with([
        'blank name' => [['full_name' => ' ']],
        'short NIK' => [['nik' => '12345']],
        'NIK with letters' => [['nik' => '31710000000000AB']],
        'future birth date' => [['birth_date' => '2999-01-01']],
        'bad phone' => [['phone' => 'abc']],
        'bad email' => [['personal_email' => 'bukan-email']],
        'bad gender' => [['gender' => 'x']],
    ]);

    it('rejects a duplicate NIK, even of an inactive employee (one ID per person)', function () {
        $nik = F::nik();
        $first = F::active(null, ['nik' => $nik]);
        expect(fn () => F::draft(null, ['nik' => $nik]))->toThrow(ValidationException::class);

        app(DeactivateEmployee::class)->handle(F::hr(), $first, 'berhenti', 'd1');
        expect(fn () => F::draft(null, ['nik' => $nik]))->toThrow(ValidationException::class)->and(Employee::count())->toBe(1);
    });

    it('rejects a unit or position that is not valid in ORG', function () {
        [$unit, $position] = F::org('AAA');
        [$otherUnit, $otherPosition] = F::org('BBB');
        $hr = F::hr();
        $create = fn (int $u, int $p) => app(CreateEmployee::class)->handle($hr, ['full_name' => 'X', 'nik' => F::nik()], ['unit_id' => $u, 'position_id' => $p], 'k-'.uniqid());

        expect(fn () => $create($unit, $otherPosition))->toThrow(ValidationException::class) // jabatan milik unit lain
            ->and(fn () => $create(9999, $position))->toThrow(ValidationException::class)
            ->and(fn () => $create($unit, 9999))->toThrow(ValidationException::class)
            ->and($create($unit, $position))->toBeInstanceOf(Employee::class);
        unset($otherUnit);
    });

    it('needs EMP.create and the right unit scope', function () {
        [$unit, $position] = F::org('SCP');
        [$otherUnit, $otherPosition] = F::org('OTH');

        expect(fn () => F::draft(O::user(['EMP.view']), [], [$unit, $position]))->toThrow(AuthorizationException::class);

        $scoped = F::hr([['unit', $unit]]);
        expect(F::draft($scoped, [], [$unit, $position]))->toBeInstanceOf(Employee::class)
            ->and(fn () => F::draft($scoped, [], [$otherUnit, $otherPosition]))->toThrow(AuthorizationException::class);
    });

    it('runs once for the same idempotency key (a repeated conversion makes one employee)', function () {
        [$unit, $position] = F::org('IDP');
        $hr = F::hr();
        $make = fn () => app(CreateEmployee::class)->handle($hr, ['full_name' => 'Satu Orang', 'nik' => '3171999999999991'], ['unit_id' => $unit, 'position_id' => $position], 'same');

        expect($make())->not->toBeNull()->and($make())->toBeNull()->and(Employee::count())->toBe(1);
    });
});

describe('lifecycle', function () {
    it('goes Draft -> Validated -> Active -> Inactive, each step audited', function () {
        $hr = F::hr();
        $employee = F::draft($hr);

        expect(app(ValidateEmployee::class)->handle($hr, $employee, 'v1')->status)->toBe('validated');
        $active = app(ActivateEmployee::class)->handle($hr, $employee->fresh(), 'a1');
        expect($active->status)->toBe('active')->and($active->activated_at)->not->toBeNull();
        $inactive = app(DeactivateEmployee::class)->handle($hr, $active, 'Mengundurkan diri', 'd1');

        expect($inactive->status)->toBe('inactive')->and($inactive->deactivation_reason)->toBe('Mengundurkan diri')->and(Employee::count())->toBe(1);
        expect(AuditLog::whereIn('action', ['employee.validated', 'employee.activated', 'employee.deactivated'])->where('critical', true)->count())->toBe(3);
    });

    it('refuses to validate incomplete data and to skip steps', function () {
        $hr = F::hr();
        [$unit, $position] = F::org('INC');
        $incomplete = app(CreateEmployee::class)->handle($hr, ['full_name' => 'Tanpa NIK'], ['unit_id' => $unit, 'position_id' => $position], 'k1');

        expect(fn () => app(ValidateEmployee::class)->handle($hr, $incomplete, 'v1'))->toThrow(ValidationException::class)
            ->and(fn () => app(ActivateEmployee::class)->handle($hr, $incomplete, 'a1'))->toThrow(ValidationException::class)
            ->and(fn () => app(DeactivateEmployee::class)->handle($hr, $incomplete, 'x', 'd1'))->toThrow(ValidationException::class);
    });

    it('does not deactivate while another module still references the employee, and needs a reason', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        app(EmployeeReferences::class)->register(fn (int $id) => $id === $employee->id ? 1 : 0);

        expect(fn () => app(DeactivateEmployee::class)->handle($hr, $employee, 'x', 'd1'))->toThrow(ValidationException::class)
            ->and(fn () => app(DeactivateEmployee::class)->handle($hr, $employee, ' ', 'd2'))->toThrow(ValidationException::class)
            ->and($employee->fresh()->status)->toBe('active');
    });

    it('freezes an inactive employee', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        app(DeactivateEmployee::class)->handle($hr, $employee, 'selesai', 'd1');

        expect(fn () => app(UpdateEmployeeProfile::class)->handle($hr, $employee->fresh(), ['phone' => '0812345678'], 'p1'))->toThrow(ValidationException::class)
            ->and(fn () => app(ChangeEmployment::class)->handle($hr, $employee->fresh(), ...[...F::org('NEW'), O::today(1), null, 'e1']))->toThrow(ValidationException::class);
    });
});

describe('profile', function () {
    it('changes contact fields directly with history; the sensitive fields too while still a draft', function () {
        $hr = F::hr();
        $employee = F::draft($hr);
        $update = fn (array $d) => app(UpdateEmployeeProfile::class)->handle($hr, $employee->fresh(), $d, 'p-'.uniqid());

        expect($update(['phone' => '0812-3456-789', 'address' => 'Jl. Merdeka 1'])->phone)->toBe('0812-3456-789');
        expect(EmployeeChange::where('kind', 'profile')->sole())->toMatchArray(['status' => 'applied'])->and(EmployeeChange::sole()->fields)->toBe(['phone', 'address']);

        $draftChange = $update(['full_name' => 'Nama Baru', 'nik' => '3171555555555555']);
        expect($draftChange->full_name)->toBe('Nama Baru')->and($draftChange->nik_masked)->toBe('3171••••••••5555');
        $summary = EmployeeChange::latest('id')->first()->summary;
        expect($summary['nik'])->toBe(['masked' => true])->and(json_encode($summary))->not->toContain('3171555555555555');
    });

    it('does not record history when nothing changed', function () {
        $hr = F::hr();
        $employee = F::draft($hr, ['phone' => '0811111111']);

        app(UpdateEmployeeProfile::class)->handle($hr, $employee, ['phone' => '0811111111'], 'p1');

        expect(EmployeeChange::count())->toBe(0);
    });

    it('sends the sensitive fields of an ACTIVE employee through approval instead of changing them directly', function () {
        $hr = F::hr();
        $employee = F::active($hr);

        expect(fn () => app(UpdateEmployeeProfile::class)->handle($hr, $employee, ['full_name' => 'Nama Lain'], 'p1'))->toThrow(ValidationException::class);
        expect($employee->fresh()->full_name)->toBe('Siti Aminah');
        expect(app(UpdateEmployeeProfile::class)->handle($hr, $employee, ['phone' => '0899999999', 'emergency_name' => 'Ibu'], 'p2')->emergency_name)->toBe('Ibu');
    });

    it('needs EMP.update, and respects the unit scope', function () {
        $employee = F::active();
        $unit = $employee->currentEmployment()->unit_id;

        expect(fn () => app(UpdateEmployeeProfile::class)->handle(O::user(['EMP.view']), $employee, ['phone' => '0811111111'], 'p1'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(UpdateEmployeeProfile::class)->handle(F::hr([['unit', $unit + 999]]), $employee, ['phone' => '0811111111'], 'p2'))->toThrow(AuthorizationException::class)
            ->and(app(UpdateEmployeeProfile::class)->handle(F::hr([['unit', $unit]]), $employee, ['phone' => '0811111111'], 'p3')->phone)->toBe('0811111111');
    });

    it('lets an employee change only their own contact data, never anything else', function () {
        $account = User::factory()->create();
        $hr = F::hr();
        $employee = F::active($hr);
        app(LinkEmployeeAccount::class)->handle($hr, $employee, $account, 'l1');
        Rbac::grant($account, Rbac::role('self-'.$account->id, ['EMP.view', 'EMP.submit']), [['own']]);
        $other = F::active($hr);
        $update = app(UpdateEmployeeProfile::class);

        $changed = $update->handle($account, $employee->fresh(), ['phone' => '0822222222', 'full_name' => 'Dipalsukan', 'join_date' => '2000-01-01'], 'o1', own: true);
        expect($changed->phone)->toBe('0822222222')->and($changed->full_name)->toBe('Siti Aminah')->and($changed->join_date->toDateString())->toBe(BusinessDate::today());
        expect(fn () => $update->handle($account, $other->fresh(), ['phone' => '0833333333'], 'o2', own: true))->toThrow(AuthorizationException::class)
            ->and($other->fresh()->phone)->toBeNull();
    });
});

describe('employment (ID never changes)', function () {
    it('adds an effective-dated unit/position version without a new employee, keeping history', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        [$unit, $position] = F::org('MOVE');

        $row = app(ChangeEmployment::class)->handle($hr, $employee, $unit, $position, O::today(6), 'Dipindah', 'e1');

        $employee = $employee->fresh();
        expect($row->version)->toBe(2)->and(Employee::count())->toBe(1)->and($employee->employee_number)->toBe('EMP-000001')->and($employee->employments)->toHaveCount(2);
        expect($employee->currentEmployment()->unit_id)->not->toBe($unit)->and($employee->currentEmployment(BusinessDate::now()->addDays(6))->unit_id)->toBe($unit);
        expect(EmployeeChange::where('kind', 'employment')->count())->toBe(1);
    });

    it('rejects a past date, a same-date clash, and an invalid unit/position pair', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        [$unit, $position] = F::org('CLASH');
        [, $wrongPosition] = F::org('WRONG');
        $change = fn (int $u, int $p, string $d) => app(ChangeEmployment::class)->handle($hr, $employee, $u, $p, $d, null, 'e-'.uniqid());

        expect(fn () => $change($unit, $position, Carbon::yesterday()->toDateString()))->toThrow(ValidationException::class)
            ->and(fn () => $change($unit, $wrongPosition, O::today(3)))->toThrow(ValidationException::class);
        $change($unit, $position, O::today(3));
        expect(fn () => $change($unit, $position, O::today(3)))->toThrow(ValidationException::class);
    });

    it('does not let a unit-scoped HR move an employee to a unit outside their scope', function () {
        $employee = F::active();
        $unit = $employee->currentEmployment()->unit_id;
        [$other, $otherPosition] = F::org('ELSE');

        expect(fn () => app(ChangeEmployment::class)->handle(F::hr([['unit', $unit]]), $employee, $other, $otherPosition, O::today(2), null, 'e1'))->toThrow(AuthorizationException::class);
    });

    it('makes ORG refuse to deactivate a unit or position that employees still use', function () {
        [$unit, $position] = F::org('USED');
        F::active(null, [], [$unit, $position]);
        $hr = O::hr();

        expect(fn () => O::unitDraft($hr, ['name' => 'Used', 'is_active' => false, 'effective_from' => O::today(1)], OrgUnit::find($unit)))->toThrow(ValidationException::class)
            ->and(fn () => O::positionDraft($hr, ['name' => 'x', 'unit_id' => $unit, 'is_active' => false, 'effective_from' => O::today(1)], OrgPosition::find($position)))->toThrow(ValidationException::class);
    });
});

describe('account link', function () {
    it('links an active account once; the account cannot serve two employees', function () {
        $hr = F::hr();
        $a = F::active($hr);
        $b = F::active($hr);
        $account = User::factory()->create();

        $linked = app(LinkEmployeeAccount::class)->handle($hr, $a, $account, 'l1');
        expect($linked->user_id)->toBe($account->id);
        expect(fn () => app(LinkEmployeeAccount::class)->handle($hr, $b, $account, 'l2'))->toThrow(ValidationException::class)
            ->and(fn () => app(LinkEmployeeAccount::class)->handle($hr, $linked, User::factory()->create(), 'l3'))->toThrow(ValidationException::class);

        $inactive = User::factory()->create();
        $inactive->forceFill(['status' => 'inactive'])->save();
        expect(fn () => app(LinkEmployeeAccount::class)->handle($hr, $b, $inactive, 'l4'))->toThrow(ValidationException::class);
    });
});
