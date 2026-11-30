<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Document\Models\Document;
use App\Modules\Employee\Actions\LinkEmployeeAccount;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeBankAccount;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\EmployeeFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Rbac;
use Tests\Support\Version as V;

/*
| UI-EMP-01 (/people/employees): direktori dengan filter dan masking, detail dengan tab, alur validasi -> aktif, perubahan sensitif sampai
| approval, profil sendiri (portal Employee), impor, dan dokumen employee.
*/

beforeEach(fn () => F::boot());

function empTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);
    $titles = array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);

    return array_values(array_diff($titles, [__('emp::emp.ui.add')]));
}

describe('directory', function () {
    it('lists by scope with filters, masks the NIK, and never prints it in full', function () {
        $group = O::unit('FACILITY', null, ['name' => 'Facility', 'type' => 'service_group']);
        $cleaning = O::unit('CLEAN', $group->id, ['name' => 'Cleaning']);
        $hr = F::hr();
        $a = F::active($hr, ['full_name' => 'Alfa Satu', 'nik' => '3171111122223333'], [$cleaning->id, O::position('P-CL', $cleaning->id)->id]);
        F::draft($hr, ['full_name' => 'Beta Dua', 'nik' => '3171444455556666'], F::org('OTH'));
        $company = F::hr();
        $scoped = F::hr([['unit', $cleaning->id]]);

        $page = $this->actingAs($company)->get(route('emp.index'));
        expect(empTitles($page))->toBe(['Alfa Satu', 'Beta Dua']);
        $page->assertSee('3171••••••••3333')->assertDontSee('3171111122223333')->assertDontSee('3171444455556666')->assertSee('Facility');
        expect(empTitles($this->actingAs($scoped)->get(route('emp.index'))))->toBe(['Alfa Satu'])
            ->and(empTitles($this->actingAs($company)->get(route('emp.index', ['status' => 'draft']))))->toBe(['Beta Dua'])
            ->and(empTitles($this->actingAs($company)->get(route('emp.index', ['group' => $group->id]))))->toBe(['Alfa Satu'])
            ->and(empTitles($this->actingAs($company)->get(route('emp.index', ['unit' => $cleaning->id]))))->toBe(['Alfa Satu'])
            ->and(empTitles($this->actingAs($company)->get(route('emp.index', ['search' => 'EMP-000002']))))->toBe(['Beta Dua']);
        $this->actingAs($company)->get(route('emp.index', ['search' => 'tidak-ada-sama-sekali']))->assertSee(__('common.ui.empty_no_results_title'));
        unset($a);
    });

    it('shows an empty state first, and hides write forms from a viewer', function () {
        $viewer = O::user(['EMP.view']);

        $this->actingAs($viewer)->get(route('emp.index'))->assertOk()->assertSee(__('emp::emp.ui.empty_title'))->assertDontSee(__('emp::emp.ui.add'));
        $this->actingAs(F::hr())->get(route('emp.index'))->assertSee(__('emp::emp.ui.add'));
    });
});

describe('workflow through the pages', function () {
    it('creates a draft, validates and activates it, then deactivates with a reason', function () {
        [$unit, $position] = F::org('OPS');
        $hr = F::hr();

        $this->actingAs($hr)->post(route('emp.store'), ['full_name' => 'Rina Wulandari', 'nik' => '3171000000000001', 'birth_date' => '1992-03-04', 'join_date' => BusinessDate::today(), 'unit_id' => $unit, 'position_id' => $position, 'key' => 'u1'])
            ->assertSessionHas('feedback.type', 'success');
        $employee = Employee::sole();
        $this->actingAs($hr)->get(route('emp.show', $employee))->assertOk()->assertSee('EMP-000001')->assertSee(__('emp::emp.ui.validate'));
        $this->actingAs($hr)->post(route('emp.validate', $employee), ['key' => 'v1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->post(route('emp.activate', $employee), ['key' => 'a1'])->assertSessionHas('feedback.type', 'success');
        expect($employee->fresh()->status)->toBe('active');
        $this->actingAs($hr)->post(route('emp.deactivate', $employee), ['key' => 'd0'])->assertSessionHasErrors('reason');
        $this->actingAs($hr)->post(route('emp.deactivate', $employee), ['reason' => 'Berhenti', 'key' => 'd1'])->assertSessionHas('feedback.type', 'success');
        expect($employee->fresh()->status)->toBe('inactive');
    });

    it('shows validation errors inline and keeps nothing', function () {
        [$unit, $position] = F::org('OPS');

        $this->actingAs(F::hr())->post(route('emp.store'), ['full_name' => 'X', 'nik' => '123', 'unit_id' => $unit, 'position_id' => $position, 'key' => 'u1'])->assertSessionHasErrors('nik');
        expect(Employee::count())->toBe(0);
    });

    it('changes contact data directly, but sends identity changes of an active employee through approval to the end', function () {
        $hr = F::hr();
        $manager = F::manager();
        $employee = F::active($hr, ['full_name' => 'Nama Lama']);

        $this->actingAs($hr)->post(route('emp.profile', $employee), ['version' => V::of($employee)] + ['phone' => '0812345678', 'address' => 'Jl. Baru 5', 'key' => 'p1'])->assertSessionHas('feedback.type', 'success');
        expect($employee->fresh()->phone)->toBe('0812345678');
        $this->actingAs($hr)->post(route('emp.profile', $employee), ['version' => V::of($employee)] + ['full_name' => 'Nama Palsu', 'key' => 'p2'])->assertSessionHasErrors('employee');
        expect($employee->fresh()->full_name)->toBe('Nama Lama');

        $this->actingAs($hr)->post(route('emp.changes.store', $employee), ['kind' => 'identity', 'full_name' => 'Nama Baru', 'reason' => 'Koreksi', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($hr)->get(route('emp.show', $employee))->assertSee(__('emp::emp.ui.change_pending'));
        $request = ApprovalRequest::where('transaction_type', 'emp.identity')->sole();
        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee('EMP-000001')->assertSee(__('apr::apr.types.emp.identity'));
        $this->actingAs($manager)->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'd1', 'version' => $request->lock_version])->assertSessionHas('feedback.type', 'success');

        expect($employee->fresh()->full_name)->toBe('Nama Baru');
        $this->actingAs($hr)->get(route('emp.show', [$employee, 'tab' => 'history']))->assertSee('Nama Lama')->assertSee('Nama Baru')->assertSee(__('emp::emp.kind.identity'));
    });

    it('requests a bank account: pending in the UI, effective only after approval, and masked', function () {
        $hr = F::hr();
        $employee = F::active($hr);

        $this->actingAs($hr)->post(route('emp.changes.store', $employee), ['kind' => 'bank', 'bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => 'Siti', 'key' => 'c1']);
        $page = $this->actingAs($hr)->get(route('emp.show', [$employee, 'tab' => 'bank']));
        $page->assertSee(__('emp::emp.ui.no_bank'))->assertSee(__('emp::emp.ui.change_pending'))->assertDontSee('1234567890');

        $request = ApprovalRequest::where('transaction_type', 'emp.bank')->sole();
        $this->actingAs(F::manager())->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'd1', 'version' => $request->lock_version]);
        $this->actingAs($hr)->get(route('emp.show', [$employee, 'tab' => 'bank']))->assertSee('Bank Contoh')->assertSee('••••••7890')->assertDontSee('1234567890');
        expect(EmployeeBankAccount::count())->toBe(1);
    });
});

describe('sensitive values', function () {
    it('offers the reveal only with the field grant, shows the value once, and audits it', function () {
        $employee = F::active(null, ['nik' => '3171999988887777']);
        $plain = F::hr();
        $granted = O::user([]);
        Rbac::grant($granted, Rbac::role('nik-'.$granted->id, ['EMP.view'], ['employee.nik' => 'view']));

        $this->actingAs($plain)->get(route('emp.show', $employee))->assertOk()->assertDontSee(__('emp::emp.ui.reveal'))->assertDontSee('3171999988887777');
        $this->actingAs($plain)->post(route('emp.reveal', [$employee, 'nik']))->assertForbidden();

        $this->actingAs($granted)->get(route('emp.show', $employee))->assertSee(__('emp::emp.ui.reveal'));
        $this->actingAs($granted)->followingRedirects()->post(route('emp.reveal', [$employee, 'nik']))->assertSee('3171999988887777');
        $this->actingAs($granted)->get(route('emp.show', $employee))->assertDontSee('3171999988887777'); // sekali saja
        expect(AuditLog::where('action', 'employee.sensitive.revealed')->count())->toBe(1);
    });
});

describe('my profile (employee portal)', function () {
    it('shows only my own record, lets me change my contact data and request a bank account', function () {
        $hr = F::hr();
        $mine = F::active($hr, ['full_name' => 'Saya Sendiri']);
        $other = F::active($hr, ['full_name' => 'Orang Lain']);
        $account = User::factory()->create();
        app(LinkEmployeeAccount::class)->handle($hr, $mine, $account, 'l1');
        Rbac::grant($account, Rbac::role('self-'.$account->id, ['PORTAL.employee', 'EMP.view', 'EMP.submit']), [['own']]);

        $this->actingAs($account)->get(route('emp.me'))->assertOk()->assertSee('Saya Sendiri')->assertDontSee('Orang Lain');
        $this->actingAs($account)->get(route('emp.show', $other))->assertNotFound();
        $this->actingAs($account)->get(route('emp.index'))->assertOk()->assertSee('Saya Sendiri')->assertDontSee('Orang Lain');

        $this->actingAs($account)->post(route('emp.profile', $mine), ['version' => V::of($mine)] + ['own' => '1', 'phone' => '0877777777', 'full_name' => 'Dipalsukan', 'key' => 'o1'])->assertSessionHas('feedback.type', 'success');
        expect($mine->fresh()->phone)->toBe('0877777777')->and($mine->fresh()->full_name)->toBe('Saya Sendiri');
        $this->actingAs($account)->post(route('emp.changes.store', $mine), ['own' => '1', 'kind' => 'bank', 'bank_name' => 'Bank', 'account_number' => '5555666677', 'account_holder' => 'Saya', 'key' => 'o2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($account)->post(route('emp.changes.store', $other), ['kind' => 'bank', 'bank_name' => 'Bank', 'account_number' => '5555666677', 'account_holder' => 'Saya', 'key' => 'o3'])->assertNotFound();
    });

    it('explains when the account is not linked to an employee yet', function () {
        $account = O::user(['EMP.view']);

        $this->actingAs($account)->get(route('emp.me'))->assertOk()->assertSee(__('emp::emp.ui.no_profile_title'));
    });
});

describe('import pages', function () {
    it('previews with masked NIK, then applies as drafts; an invalid file offers no apply in all-or-nothing mode', function () {
        F::org('OPS');
        $hr = F::hr();
        $good = json_encode([['full_name' => 'Impor Satu', 'nik' => '3171000000000201', 'join_date' => BusinessDate::today(), 'unit_code' => 'OPS', 'position_code' => 'POS-OPS']]);

        $url = $this->actingAs($hr)->post(route('emp.import.preview'), ['file' => UploadedFile::fake()->createWithContent('emp.json', $good)])->headers->get('Location');
        $this->actingAs($hr)->get($url)->assertOk()->assertSee(__('emp::emp.ui.preview_valid', ['count' => 1]))->assertSee('3171••••••••0201')->assertDontSee('3171000000000201');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->actingAs($hr)->post(route('emp.import.apply'), ['token' => $q['token'], 'key' => 'i1'])->assertRedirect(route('emp.index'))->assertSessionHas('feedback.type', 'success');
        expect(Employee::sole()->status)->toBe('draft');

        $bad = json_encode([['full_name' => 'Salah', 'nik' => '12', 'join_date' => BusinessDate::today(), 'unit_code' => 'OPS', 'position_code' => 'POS-OPS']]);
        $url2 = $this->actingAs($hr)->post(route('emp.import.preview'), ['file' => UploadedFile::fake()->createWithContent('bad.json', $bad)])->headers->get('Location');
        $this->actingAs($hr)->get($url2)->assertSee(__('emp::emp.errors.nik_format'))->assertDontSee(__('emp::emp.ui.apply_as_drafts'));
        $this->actingAs($hr)->post(route('emp.import.preview'), ['file' => UploadedFile::fake()->createWithContent('x.txt', 'abc')])->assertSessionHasErrors('file');
    });

    it('does not let another user apply my preview, and keeps the file content encrypted in the session', function () {
        F::org('OPS');
        $hr = F::hr();
        $good = json_encode([['full_name' => 'Rahasia', 'nik' => '3171000000000301', 'join_date' => BusinessDate::today(), 'unit_code' => 'OPS', 'position_code' => 'POS-OPS']]);
        $url = $this->actingAs($hr)->post(route('emp.import.preview'), ['file' => UploadedFile::fake()->createWithContent('emp.json', $good)])->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        expect(json_encode(session()->all()))->not->toContain('3171000000000301');
        $this->actingAs(F::hr())->post(route('emp.import.apply'), ['token' => $q['token'], 'key' => 'i2'])->assertNotFound();
        expect(Employee::count())->toBe(0);
    });
});

describe('documents tab', function () {

    it('lists the employee documents on the tab for someone who may see both', function () {
        Storage::fake('documents');
        $hr = F::hr();
        $both = O::user(['EMP.view', 'DOC.create', 'DOC.view']);
        $employee = F::active($hr);

        $this->actingAs($both)->post(route('documents.store'), ['employee_id' => $employee->id, 'category' => 'identity', 'title' => 'KTP Karyawan', 'key' => 'dk1',
            'file' => UploadedFile::fake()->createWithContent('ktp.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF")])->assertRedirect(route('emp.show', [$employee, 'tab' => 'documents']));
        $document = Document::sole();
        expect($document->owner_type)->toBe('employee')->and($document->owner_id)->toBe($employee->id)->and($document->unit_id)->toBe($employee->currentEmployment()->unit_id);

        $this->actingAs($both)->get(route('emp.show', [$employee, 'tab' => 'documents']))->assertOk()->assertSee('KTP Karyawan');
        $this->actingAs($hr)->get(route('emp.show', [$employee, 'tab' => 'documents']))->assertSee(__('emp::emp.ui.no_doc_access'))->assertDontSee('KTP Karyawan'); // tanpa DOC.view
        $this->actingAs($both)->post(route('documents.store'), ['employee_id' => 99999, 'category' => 'identity', 'key' => 'dk2', 'file' => UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n%%EOF")])->assertNotFound();
        unset($document);
    });
});
