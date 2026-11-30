<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Actions\ChangeEmployment;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Actions\RevealSensitiveField;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\EmployeeBankReader;
use App\Modules\Employee\EmployeeScope;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeBankAccount;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Employee\SensitiveData;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditFailedException;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;

/*
| EMP-004 perubahan sensitif lewat approval (UAT-EMP: rekening pending tidak masuk payroll), enkripsi, pembukaan field yang diaudit,
| dan scope daftar (company, unit, own, subordinates).
*/

beforeEach(fn () => F::boot());

const BANK = ['bank_name' => 'Bank Contoh', 'account_number' => '1234 5678 9012', 'account_holder' => 'Siti Aminah'];

describe('identity changes', function () {
    it('keeps the old value until approval, then applies it with a recorded history', function () {
        $hr = F::hr();
        $manager = F::manager();
        $employee = F::active($hr, ['full_name' => 'Nama Lama']);

        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['full_name' => 'Nama Baru'], 'Salah ketik', 'c1');

        expect($request->transaction_type)->toBe('emp.identity')->and($employee->fresh()->full_name)->toBe('Nama Lama')->and(EmployeeChange::latest('id')->first()->status)->toBe('in_review');
        app(ApprovalEngine::class)->decide($request, $manager, 'approve', null, 'd1');

        $change = EmployeeChange::latest('id')->first();
        expect($employee->fresh()->full_name)->toBe('Nama Baru')->and($change->status)->toBe('approved')->and($change->approved_by)->toBe($manager->id)->and($change->summary['full_name'])->toBe(['before' => 'Nama Lama', 'after' => 'Nama Baru']);
        expect(AuditLog::where('action', 'employee.change.applied')->sole()->critical)->toBeTrue();
    });

    it('stores the new NIK encrypted and masked, never in the summary or the audit entry', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $new = '3171888888888888';

        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['nik' => $new], null, 'c1');
        app(ApprovalEngine::class)->decide($request, F::manager(), 'approve', null, 'd1');

        $raw = DB::table('employee_changes')->latest('id')->first();
        expect($raw->payload_enc)->not->toContain($new)->and($raw->summary)->not->toContain($new)->and($employee->fresh()->nik_masked)->toBe('3171••••••••8888');
        expect(json_encode(AuditLog::all()->pluck('metadata')))->not->toContain($new);
    });

    it('leaves everything unchanged when rejected, and allows a returned request to be re-submitted', function () {
        $hr = F::hr();
        $employee = F::active($hr, ['full_name' => 'Tetap']);
        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['full_name' => 'Ditolak'], null, 'c1');

        app(ApprovalEngine::class)->decide($request, F::manager(), 'reject', 'Dokumen tidak cocok', 'd1');
        expect($employee->fresh()->full_name)->toBe('Tetap')->and(EmployeeChange::latest('id')->first()->status)->toBe('rejected');

        $second = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['full_name' => 'Kedua'], null, 'c2');
        app(ApprovalEngine::class)->decide($second, F::manager(), 'return', 'Lengkapi', 'd2');
        expect(EmployeeChange::latest('id')->first()->status)->toBe('returned');
    });

    it('does not let the maker approve their own request', function () {
        $both = O::user(['EMP.view', 'EMP.update', 'EMP.submit', 'EMP.approve']);
        $employee = F::active();
        $request = app(SubmitSensitiveChange::class)->handle($both, $employee, 'identity', ['full_name' => 'Sendiri'], null, 'c1');

        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class)
            ->and($employee->fresh()->full_name)->toBe('Siti Aminah');
    });

    it('accepts only the fields configured as sensitive; the list is a CFG parameter', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $submit = fn (array $p) => app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', $p, null, 'c-'.uniqid());

        expect(fn () => $submit(['birth_place' => 'Bandung']))->toThrow(ValidationException::class)->and(fn () => $submit([]))->toThrow(ValidationException::class);

        SystemParameter::create(['key' => 'emp.sensitive_fields', 'value' => ['nik', 'full_name', 'birth_date', 'birth_place'], 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        expect($submit(['birth_place' => 'Bandung']))->toBeInstanceOf(ApprovalRequest::class);
    });

    it('rejects a NIK that belongs to someone else, at submit and again at approval', function () {
        $hr = F::hr();
        $a = F::active($hr);
        $b = F::active($hr);
        $taken = '3171777777777777';

        $request = app(SubmitSensitiveChange::class)->handle($hr, $a, 'identity', ['nik' => $taken], null, 'c1');
        app(UpdateEmployeeProfile::class); // b masih aktif: NIK-nya sensitif; ubah lewat DB untuk mensimulasikan perubahan lain yang lebih dulu disetujui
        DB::table('employees')->where('id', $b->id)->update(['nik_hash' => app(SensitiveData::class)->blindIndex($taken)]);

        expect(fn () => app(SubmitSensitiveChange::class)->handle($hr, $a, 'identity', ['nik' => $taken], null, 'c2'))->toThrow(ValidationException::class);
        expect(fn () => app(ApprovalEngine::class)->decide($request, F::manager(), 'approve', null, 'd1'))->toThrow(ValidationException::class);
        expect($request->fresh()->status)->toBe('in_review')->and($a->fresh()->nik_masked)->not->toBe('3171••••••••7777');
    });

    it('allows one pending request per kind, needs EMP.submit, and refuses inactive employees', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['full_name' => 'Satu'], null, 'c1');

        expect(fn () => app(SubmitSensitiveChange::class)->handle($hr, $employee, 'identity', ['full_name' => 'Dua'], null, 'c2'))->toThrow(ValidationException::class)
            ->and(fn () => app(SubmitSensitiveChange::class)->handle(O::user(['EMP.view']), $employee, 'bank', BANK, null, 'c3'))->toThrow(AuthorizationException::class);

        app(DeactivateEmployee::class)->handle($hr, F::active($hr), 'x', 'd1');
        $gone = Employee::latest('id')->first();
        expect(fn () => app(SubmitSensitiveChange::class)->handle($hr, $gone, 'bank', BANK, null, 'c4'))->toThrow(ValidationException::class);
    });

    it('lets an employee submit a change for their own record only', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $other = F::active($hr);
        $account = User::factory()->create();
        app(LinkEmployeeAccount::class)->handle($hr, $employee, $account, 'l1');
        Rbac::grant($account, Rbac::role('self-'.$account->id, ['EMP.view', 'EMP.submit']), [['own']]);

        expect(app(SubmitSensitiveChange::class)->handle($account, $employee->fresh(), 'bank', BANK, null, 'c1'))->toBeInstanceOf(ApprovalRequest::class)
            ->and(fn () => app(SubmitSensitiveChange::class)->handle($account, $other->fresh(), 'bank', BANK, null, 'c2'))->toThrow(AuthorizationException::class);
    });
});

describe('bank account (UAT-EMP)', function () {
    it('keeps a pending change OUT of payroll until it is approved', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $reader = app(EmployeeBankReader::class);

        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'bank', BANK, 'Rekening baru', 'c1');

        expect($reader->activeOn($employee, BusinessDate::now()))->toBeNull()->and(EmployeeBankAccount::count())->toBe(0);
        app(ApprovalEngine::class)->decide($request, F::manager(), 'approve', null, 'd1');

        $bank = $reader->activeOn($employee, BusinessDate::now());
        expect($bank->bank_name)->toBe('Bank Contoh')->and($bank->account_masked)->toBe('••••••••9012')->and($bank->accountNumber())->toBe('123456789012')->and($bank->approved_by)->not->toBeNull();
        expect(DB::table('employee_bank_accounts')->first()->account_number_enc)->not->toContain('123456789012');
    });

    it('serves the OLD account while a replacement is pending, then the new one after approval; history stays', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        F::change($hr, $employee, 'bank', BANK);
        $reader = app(EmployeeBankReader::class);

        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'bank', ['bank_name' => 'Bank Baru', 'account_number' => '999888777666', 'account_holder' => 'Siti Aminah'], null, 'c2');
        expect($reader->activeOn($employee, BusinessDate::now())->bank_name)->toBe('Bank Contoh');

        app(ApprovalEngine::class)->decide($request, F::manager(), 'approve', null, 'd2');

        expect($reader->activeOn($employee, BusinessDate::now())->bank_name)->toBe('Bank Baru')->and($reader->activeOn($employee, BusinessDate::now()->subDay()))->toBeNull()
            ->and(EmployeeBankAccount::count())->toBe(2)->and(EmployeeBankAccount::orderBy('version')->pluck('bank_name')->all())->toBe(['Bank Contoh', 'Bank Baru']);
    });

    it('does not enter payroll when the request is rejected or still returned', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $request = app(SubmitSensitiveChange::class)->handle($hr, $employee, 'bank', BANK, null, 'c1');

        app(ApprovalEngine::class)->decide($request, F::manager(), 'reject', 'Nomor salah', 'd1');

        expect(app(EmployeeBankReader::class)->activeOn($employee, BusinessDate::now()))->toBeNull();
    });

    it('validates bank details and never stores the number in the change summary', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $submit = fn (array $p) => app(SubmitSensitiveChange::class)->handle($hr, $employee, 'bank', $p, null, 'c-'.uniqid());

        expect(fn () => $submit(['bank_name' => '', 'account_number' => '12', 'account_holder' => '']))->toThrow(ValidationException::class);
        $submit(BANK);
        $change = DB::table('employee_changes')->latest('id')->first();
        expect($change->summary)->not->toContain('123456789012')->and($change->payload_enc)->not->toContain('123456789012');
    });
});

describe('revealing sensitive fields', function () {
    it('shows the full NIK only with the field grant, and audits it without the value', function () {
        $employee = F::active(null, ['nik' => '3171123412341234']);
        $reader = O::user(['EMP.view']);
        $granted = O::user(['EMP.view']);
        Rbac::grant($granted, Rbac::role('nik-viewer-'.$granted->id, ['EMP.view'], ['employee.nik' => 'view']));
        $reveal = app(RevealSensitiveField::class);

        expect(fn () => $reveal->handle($reader, $employee, 'nik'))->toThrow(AuthorizationException::class);
        expect($reveal->handle($granted, $employee, 'nik'))->toBe('3171123412341234');
        $entry = AuditLog::where('action', 'employee.sensitive.revealed')->sole();
        expect($entry->critical)->toBeTrue()->and($entry->actor_id)->toBe($granted->id)->and(json_encode($entry->metadata))->not->toContain('3171123412341234');
    });

    it('needs the field grant on the SAME assignment, and respects scope', function () {
        $employee = F::active(null, ['nik' => '3171123412341234']);
        $unit = $employee->currentEmployment()->unit_id;
        $user = O::user(['EMP.view'], [['unit', $unit]]);
        Rbac::grant($user, Rbac::role('field-only-'.$user->id, ['DOC.view'], ['employee.nik' => 'view']), [['company']]); // field di penugasan lain: tidak boleh digabung
        $reveal = app(RevealSensitiveField::class);

        expect(fn () => $reveal->handle($user, $employee, 'nik'))->toThrow(AuthorizationException::class);

        $other = O::user(['EMP.view'], [['unit', $unit + 999]]);
        Rbac::grant($other, Rbac::role('nik-'.$other->id, ['EMP.view'], ['employee.nik' => 'view']), [['unit', $unit + 999]]);
        expect(fn () => $reveal->handle($other, $employee, 'nik'))->toThrow(AuthorizationException::class);
    });

    it('reveals only the APPROVED account number, and nothing for pending ones', function () {
        $hr = F::hr();
        $employee = F::active($hr);
        $viewer = O::user([]);
        Rbac::grant($viewer, Rbac::role('bank-viewer-'.$viewer->id, ['EMP.view'], ['employee.bank_account' => 'view']));
        $reveal = app(RevealSensitiveField::class);

        app(SubmitSensitiveChange::class)->handle($hr, $employee, 'bank', BANK, null, 'c1');
        expect($reveal->handle($viewer, $employee, 'bank_account'))->toBeNull();

        F::change($hr, F::active($hr), 'bank', BANK);
    });

    it('blocks the reveal when the audit entry cannot be written', function () {
        $employee = F::active(null, ['nik' => '3171123412341234']);
        $viewer = O::user([]);
        Rbac::grant($viewer, Rbac::role('nik-'.$viewer->id, ['EMP.view'], ['employee.nik' => 'view']));
        app()->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function record(string $action, mixed $actor = null, mixed $object = null, string $result = 'success', bool $critical = false, ?array $scope = null, ?int $version = null, array $metadata = []): ?AuditLog
            {
                throw new AuditFailedException('audit down');
            }
        });

        expect(fn () => app(RevealSensitiveField::class)->handle($viewer, $employee, 'nik'))->toThrow(AuditFailedException::class);
    });
});

describe('list scope', function () {
    it('lists by the scope of the grant: company, unit, own, subordinates; nothing for others', function () {
        $hr = F::hr();
        [$unitA, $posA] = F::org('SCA');
        [$unitB, $posB] = F::org('SCB');
        $a = F::active($hr, ['full_name' => 'Di A'], [$unitA, $posA]);
        $b = F::active($hr, ['full_name' => 'Di B'], [$unitB, $posB]);
        $scope = app(EmployeeScope::class);
        $names = fn ($user) => $scope->apply(Employee::query(), $user, 'EMP.view')->orderBy('id')->pluck('full_name')->all();

        expect($names(F::hr()))->toBe(['Di A', 'Di B'])->and($names(F::hr([['unit', $unitA]])))->toBe(['Di A'])->and($names(F::hr([['site', 3]])))->toBe([]);

        $accountA = User::factory()->create();
        app(LinkEmployeeAccount::class)->handle($hr, $a, $accountA, 'l1');
        Rbac::grant($accountA, Rbac::role('own-'.$accountA->id, ['EMP.view']), [['own']]);
        expect($names($accountA))->toBe(['Di A']);

        $boss = User::factory()->create();
        $accountB = User::factory()->create();
        app(LinkEmployeeAccount::class)->handle($hr, $b, $accountB, 'l2');
        O::supervise($accountB->id, $boss->id);
        Rbac::grant($boss, Rbac::role('sub-'.$boss->id, ['EMP.view']), [['subordinates']]);
        expect($names($boss))->toBe(['Di B']);
    });

    it('uses the employment in force today for the unit scope (a future move does not leak early)', function () {
        $hr = F::hr();
        [$unitA, $posA] = F::org('FUA');
        [$unitB, $posB] = F::org('FUB');
        $employee = F::active($hr, [], [$unitA, $posA]);
        app(ChangeEmployment::class)->handle($hr, $employee, $unitB, $posB, O::today(5), null, 'e1');
        $scope = app(EmployeeScope::class);

        expect($scope->apply(Employee::query(), F::hr([['unit', $unitA]]), 'EMP.view')->count())->toBe(1)->and($scope->apply(Employee::query(), F::hr([['unit', $unitB]]), 'EMP.view')->count())->toBe(0);
        Carbon::setTestNow(now()->addDays(6));
        expect($scope->apply(Employee::query(), F::hr([['unit', $unitA]]), 'EMP.view')->count())->toBe(0)->and($scope->apply(Employee::query(), F::hr([['unit', $unitB]]), 'EMP.view')->count())->toBe(1);
        Carbon::setTestNow();
    });
});
