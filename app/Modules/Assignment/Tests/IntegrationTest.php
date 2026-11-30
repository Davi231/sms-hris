<?php

use App\Models\User;
use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\EmployeeScope;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgReferences;
use App\Modules\Project\Actions\CloseProject;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\StartClosing;
use App\Modules\Project\Actions\UnlinkProjectSite;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Rbac\Database\Seeders\RoleMatrix;
use App\Modules\Site\Actions\DeactivateSite;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as F;
use Tests\Support\EmployeeFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures;
use Tests\Support\SiteFixtures;

/*
| Sambungan ASN: PRO (penghalang penutupan, pemendekan periode, lepas site), CLI (jumlah tenaga ditempatkan), EMP (nonaktif dan scope proyek/site/
| wilayah dari penempatan berjalan), ORG (jabatan dipakai).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

describe('project', function () {
    it('blocks closing while a placement is open, naming only employee numbers', function () {
        $slot = F::slot();
        $employee = F::employee(['full_name' => 'Nama Rahasia']);
        $row = F::place($employee, $slot);
        $manager = ProjectFixtures::manager();
        app(StartClosing::class)->handle($manager, $slot['project'], 'Selesai', 'c1');
        $close = fn () => app(CloseProject::class)->handle($manager, $slot['project']->fresh(), 'Selesai', true, 'cl-'.uniqid());

        $blockers = app(ProjectIntegrations::class)->blockers($slot['project']->id);
        expect($blockers['unknown'])->not->toContain('assignments')->and($blockers['known']['assignments'])->toBe([['label' => $employee->employee_number]])
            ->and($close)->toThrow(ValidationException::class);

        Carbon::setTestNow('2026-11-03 03:00:00');
        app(ChangeAssignmentEnd::class)->handle(F::manager(), $row, F::day(-1), 'Proyek selesai', 'e1');
        expect($close()->status)->toBe('closed');
    });

    it('counts a scheduled placement too, but not a cancelled one', function () {
        $slot = F::slot();
        $row = F::place(null, $slot, ['start_date' => F::day(10)]);
        $blockers = fn () => app(ProjectIntegrations::class)->blockers($slot['project']->id)['known']['assignments'];

        expect($blockers())->toHaveCount(1);
        $row->update(['cancelled_at' => now()]);
        expect($blockers())->toBe([]);
    });

    it('does not let the project end before a placement does', function () {
        $slot = F::slot();
        F::place(null, $slot, ['end_date' => F::day(60)]);
        $manager = ProjectFixtures::manager();
        $end = fn (int $days) => app(SaveProject::class)->handle($manager, $slot['project']->fresh(), ['end_date' => F::day($days)], 'p-'.uniqid());

        expect(fn () => $end(59))->toThrow(ValidationException::class)->and($end(60)->end_date->toDateString())->toBe(F::day(60));
    });

    it('does not unlink a site that an open placement uses', function () {
        $slot = F::slot();
        $row = F::place(null, $slot);
        $manager = ProjectFixtures::manager();
        $unlink = fn () => app(UnlinkProjectSite::class)->handle($manager, $slot['project']->fresh(), $slot['site']->id, 'u-'.uniqid());

        expect($unlink)->toThrow(ValidationException::class);
        Carbon::setTestNow('2026-11-03 03:00:00');
        app(ChangeAssignmentEnd::class)->handle(F::manager(), $row, F::day(-1), 'Pindah', 'e1');
        expect($unlink()->is_active)->toBeFalse();
    });
});

it('counts each employee placed today once on the client summary', function () {
    $slot = F::slot();
    $client = $slot['project']->client_id;
    $second = F::slot(['client_id' => $client]);
    $employee = F::employee();
    app(ClientIntegrations::class);
    $summary = fn () => app(ClientIntegrations::class)->summary($client)['employees_placed'];

    expect($summary())->toBe(0);
    F::place($employee, $slot, ['end_date' => F::day(5)]);
    F::place($employee, $second, ['start_date' => F::day(6)]);
    F::place(null, $second, ['start_date' => F::day(20)]);
    expect($summary())->toBe(1);
    F::place(null, $slot);
    expect($summary())->toBe(2);
});

describe('site', function () {
    it('cannot be deactivated while a placement there is running or scheduled', function () {
        $slot = F::slot();
        $employee = F::employee(['full_name' => 'Nama Rahasia']);
        $running = F::place($employee, $slot);
        F::place(); // site lain tidak ikut menahan
        $manager = SiteFixtures::manager();
        $off = fn (string $key = 'sd1') => app(DeactivateSite::class)->handle($manager, $slot['site']->fresh(), 'Tutup', $key);

        expect($off)->toThrow(ValidationException::class, __('site::site.errors.in_use'))
            ->and(__('site::site.errors.in_use'))->not->toContain($employee->employee_number)
            ->and($slot['site']->fresh()->status)->toBe('active')->and(AuditLog::where('action', 'site.deactivated')->count())->toBe(0);

        Carbon::setTestNow('2026-11-03 03:00:00');
        app(ChangeAssignmentEnd::class)->handle(F::manager(), $running, F::day(-1), 'Pindah', 'e1');
        $planned = F::place(null, $slot, ['start_date' => F::day(10)]);
        expect($off)->toThrow(ValidationException::class);

        app(CancelAssignment::class)->handle(F::manager(), $planned, 'Batal', 'c1');
        expect($off()->status)->toBe('inactive'); // kunci yang sama boleh dipakai ulang setelah ditolak
    });

    it('shows the refusal on the site page', function () {
        $slot = F::slot();
        F::place(null, $slot);

        $this->actingAs(SiteFixtures::manager())->post(route('site.deactivate', $slot['site']), ['reason' => 'Tutup', 'key' => 'sd-web'])->assertSessionHasErrors('site');
        expect($slot['site']->fresh()->status)->toBe('active');
    });

    it('does not extend a placement on a site that is no longer active, but still lets it end earlier', function () {
        $slot = F::slot();
        $row = F::place(null, $slot, ['end_date' => F::day(30)]);
        $slot['site']->update(['status' => 'inactive']); // data lama: site dinonaktifkan sebelum aturan ini
        $end = fn (int $days) => app(ChangeAssignmentEnd::class)->handle(F::manager(), $row->fresh(), F::day($days), 'Ubah', 'e-'.uniqid());

        expect(fn () => $end(60))->toThrow(ValidationException::class, __('asn::asn.errors.site'))->and($end(10)->end_date->toDateString())->toBe(F::day(10));
    });
});

describe('employee and organization', function () {
    it('keeps an employee with an open placement from being deactivated', function () {
        $employee = F::employee();
        $row = F::place($employee);
        $hr = EmployeeFixtures::hr();
        $off = fn () => app(DeactivateEmployee::class)->handle($hr, $employee->fresh(), 'Keluar', 'd-'.uniqid());

        expect($off)->toThrow(ValidationException::class);
        Carbon::setTestNow('2026-11-03 03:00:00');
        app(ChangeAssignmentEnd::class)->handle(F::manager(), $row, F::day(-1), 'Keluar', 'e1');
        expect($off()->status)->toBe('inactive');
    });

    it('counts an open placement as a reference to its position', function () {
        $slot = F::slot();
        $row = F::place(null, $slot);
        $count = fn () => app(OrgReferences::class)->count('position', $slot['position'], BusinessDate::now());
        $before = $count();
        $row->update(['cancelled_at' => now()]);

        expect($before - $count())->toBe(1);
    });

    it('applies project, site, and region scope to the employee while the placement is current', function () {
        $region = SiteFixtures::region('AAA');
        $slot = F::slot([], ['region_id' => $region->id]);
        $employee = F::employee();
        F::employee();
        F::place($employee, $slot, ['start_date' => F::day(5), 'end_date' => F::day(10)]);
        $viewers = fn () => [
            O::user(['EMP.view'], [['project', $slot['project']->id]]), O::user(['EMP.view'], [['site', $slot['site']->id]]), O::user(['EMP.view'], [['region', $region->id]]),
        ];
        $sees = fn (User $user) => [
            app(EmployeeScope::class)->apply(Employee::query(), $user, 'EMP.view')->pluck('id')->all(),
            Gate::forUser($user)->allows('EMP.view', $employee->fresh()),
        ];

        foreach ($viewers() as $user) {
            expect($sees($user))->toBe([[], false]); // belum mulai
        }

        Carbon::setTestNow('2026-11-08 03:00:00');
        foreach ($viewers() as $user) {
            expect($sees($user))->toBe([[$employee->id], true]);
        }

        Carbon::setTestNow('2026-11-13 03:00:00');
        foreach ($viewers() as $user) {
            expect($sees($user))->toBe([[], false]); // sudah selesai
        }
    });

    it('changes no seeded role: none can view employees by project, site, or region', function () {
        $widened = array_keys(array_filter(RoleMatrix::roles(), fn (array $role) => in_array('EMP.view', $role['permissions'], true) && in_array($role['scope'], ['project', 'site', 'region'], true)));

        expect($widened)->toBe([]);
    });
});
