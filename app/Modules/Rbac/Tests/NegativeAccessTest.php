<?php

use App\Models\User;
use App\Support\Scope\FieldFilter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;
use Tests\Support\ScopedThing;

/*
| Akses negatif RBAC = UX-04 s.d. UX-09 pada rute uji (PRD bagian N), memakai template
| NegativeAccess (dimensi ROLE, SCOPE, URL). Rute uji meniru pola rute modul nyata:
| `can:MODUL.aksi` + cek objek lewat Gate (AccessEvaluator).
*/

beforeEach(function () {
    Cache::put('batch.status', 'submitted');

    // UX-04: endpoint approve
    Route::middleware(['web', 'auth', 'can:PAY.approve'])->post('/_ux/batches/{batch}/approve', function () {
        Cache::put('batch.status', 'approved');

        return 'approved';
    });

    // UX-05: slip karyawan B lewat URL
    Route::middleware(['web', 'auth'])->get('/_ux/slips/{owner}', function (int $owner) {
        Gate::authorize('PAY.view', new ScopedThing(['owner_user_id' => $owner]));

        return "Slip milik {$owner}: Rp 12.345.678";
    });

    // UX-06: ekspor dengan field terbatas
    Route::middleware(['web', 'auth', 'can:TAX.export'])->get('/_ux/export', function () {
        return response()->json(app(FieldFilter::class)->apply(auth()->user(),
            ['name' => 'Budi', 'salary' => 9_000_000, 'bank_account' => '123-456', 'tax' => 450_000],
            ['salary' => 'employee.salary', 'bank_account' => 'employee.bank_account', 'tax' => 'payroll.tax_components'],
            'TAX.export'));
    });

    // UX-07: client mengganti ID proyek
    Route::middleware(['web', 'auth'])->get('/_ux/projects/{project}/summary', function (int $project) {
        Gate::authorize('CPT.view', new ScopedThing(['project' => $project]));

        return "Proyek {$project}: 48 hadir, lampiran proyek-{$project}.pdf";
    });

    // UX-08: pelamar memeriksa status orang lain
    Route::middleware(['web', 'auth'])->get('/_ux/applications/{owner}', function (int $owner) {
        Gate::authorize('CAR.track', new ScopedThing(['owner_user_id' => $owner]));

        return "Lamaran {$owner}: tahap interview";
    });

    // UX-09 + akses halaman biasa
    Route::middleware(['web', 'auth', 'can:PAY.view'])->get('/_ux/payroll', fn () => 'payroll');
});

it('UX-04: payroll staff cannot reach the approve endpoint and the batch status stays', function () {
    $staff = User::factory()->create();
    Rbac::grant($staff, Rbac::role('payroll_staff', ['PAY.view', 'PAY.calculate', 'PAY.adjust', 'PAY.submit']));

    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/_ux/batches/1/approve', fn () => $staff, 403,
        unchanged: fn () => expect(Cache::get('batch.status'))->toBe('submitted')));
});

it('UX-05: employee A opening slip B by URL gets 404 and no data of B', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    Rbac::grant($a, Rbac::role('employee', ['PAY.view']), [['own']]);

    $this->actingAs($a)->get("/_ux/slips/{$b->id}")->assertNotFound()->assertDontSee('12.345.678')->assertDontSee("milik {$b->id}");
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/_ux/slips/{$b->id}", fn () => $a, 404));
    $this->actingAs($a)->get("/_ux/slips/{$a->id}")->assertOk()->assertSee('12.345.678');
});

it('UX-06: tax without a field grant gets neither bank account nor salary in the API/export', function () {
    $tax = User::factory()->create();
    Rbac::grant($tax, Rbac::role('tax_staff', ['TAX.view', 'TAX.export'], ['payroll.tax_components' => 'view']));

    $response = $this->actingAs($tax)->get('/_ux/export')->assertOk();

    expect($response->json())->toBe(['name' => 'Budi', 'tax' => 450000])
        ->and($response->getContent())->not->toContain('bank_account')->not->toContain('123-456')->not->toContain('9000000');
});

it('UX-06: the explicit field grant makes the field appear', function () {
    $tax = User::factory()->create();
    Rbac::grant($tax, Rbac::role('tax_staff', ['TAX.view', 'TAX.export'], ['payroll.tax_components' => 'view', 'employee.bank_account' => 'view']));

    expect($this->actingAs($tax)->get('/_ux/export')->json())->toHaveKeys(['tax', 'bank_account'])->not->toHaveKey('salary');
});

it('UX-07: client A changing the project id to B is rejected without leaking anything', function () {
    $client = User::factory()->create();
    Rbac::grant($client, Rbac::role('client_pic', ['CPT.view', 'CPT.feedback']), [['project', 1]]);

    $this->actingAs($client)->get('/_ux/projects/2/summary')->assertNotFound()->assertDontSee('48 hadir')->assertDontSee('proyek-2.pdf')->assertDontSee('Proyek 2');
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/_ux/projects/2/summary', fn () => $client, 404));
    $this->actingAs($client)->get('/_ux/projects/1/summary')->assertOk();
});

it('UX-08: an applicant cannot check someone else\'s status but still sees their own', function () {
    $mine = User::factory()->create();
    $other = User::factory()->create();
    Rbac::grant($mine, Rbac::role('applicant', ['CAR.apply', 'CAR.track']), [['own']]);

    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/_ux/applications/{$other->id}", fn () => $mine, 404));
    $this->actingAs($mine)->get("/_ux/applications/{$mine->id}")->assertOk()->assertSee('tahap interview');
});

it('UX-09: a role revoked while the user is on a page is refused on the next request', function () {
    $user = User::factory()->create();
    $assignment = Rbac::grant($user, Rbac::role('payroll', ['PAY.view']));

    $this->actingAs($user)->get('/_ux/payroll')->assertOk();

    $assignment->update(['status' => 'revoked']);
    $user->increment('permission_version');

    $this->actingAs($user->fresh())->get('/_ux/payroll')->assertForbidden();
});

it('refuses direct URLs without permission and sends guests to login (URL dimension)', function () {
    $nobody = User::factory()->create();

    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'GET', '/_ux/payroll', fn () => $nobody, 403));
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'GET', '/_ux/export', fn () => $nobody, 403));
    NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'GET', '/_ux/payroll', null, 302));
});
