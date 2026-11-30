<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientContact;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeEmployment;
use App\Modules\Kpi\Database\Seeders\KpiSeeder;
use App\Modules\Kpi\Models\KpiTarget;
use App\Modules\Leave\Models\LeaveBalanceEntry;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Overtime\Database\Seeders\OvertimeSeeder;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Performance\Database\Seeders\PerformanceSeeder;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftPattern;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\AttendanceFixtures;
use Tests\Support\ClientFixtures;
use Tests\Support\EmployeeFixtures;
use Tests\Support\FormFixtures;
use Tests\Support\KpiFixtures;
use Tests\Support\LeaveFixtures;
use Tests\Support\ManpowerFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\OvertimeFixtures;
use Tests\Support\PerformanceFixtures;
use Tests\Support\ProjectFixtures;
use Tests\Support\ShiftFixtures;
use Tests\Support\SiteFixtures;
use Tests\Support\WorkFixtures;

/*
| UX-14: dua admin mengubah record yang sama → yang kedua mendapat konflik versi; tidak ada simpanan yang menimpa diam-diam.
| Setiap formulir ubah Fase 1 harus membawa field `version`, dan server menolak versi usang maupun permintaan tanpa versi.
*/

beforeEach(fn () => ManpowerFixtures::boot());
afterEach(fn () => Carbon::setTestNow());

/** Versi yang disisipkan halaman pada formulir dengan action itu. */
function formVersion($test, User $user, string $page, string $action): string
{
    $html = $test->actingAs($user)->get($page)->assertOk()->getContent();
    expect(preg_match('#<form[^>]*action="'.preg_quote($action, '#').'"[^>]*>(.*?)</form>#s', $html, $form))->toBe(1, "formulir {$action} tidak ada");
    expect(preg_match('/name="version" value="([a-f0-9]{64})"/', $form[1], $version))->toBe(1, "formulir {$action} tanpa field version");

    return $version[1];
}

/** @return array{0: User, 1: string, 2: string, 3: array, 4: array, 5: Closure} pengguna, halaman, action, isian A, isian B, pembaca keadaan */
function staleCase(string $name): array
{
    $day = fn (int $plus) => now('Asia/Jakarta')->addDays($plus)->toDateString();

    switch ($name) {
        case 'client':
            $client = ClientFixtures::active();

            return [ClientFixtures::ops(), route('cli.show', $client), route('cli.update', $client), ['name' => 'Nama Dari A'], ['name' => 'Nama Dari B'], fn () => Client::find($client->id)->name];
        case 'client contact':
            $client = ClientFixtures::active();
            $contact = $client->primaryContact();
            $base = ['phone' => '0215550000', 'is_primary' => '1', 'is_active' => '1'];

            return [ClientFixtures::ops(), route('cli.show', [$client, 'tab' => 'contacts']), route('cli.contacts.update', [$client, $contact]), $base + ['name' => 'PIC Dari A'], $base + ['name' => 'PIC Dari B'], fn () => ClientContact::find($contact->id)->name];
        case 'project':
            $project = ProjectFixtures::active();

            return [ProjectFixtures::manager(), route('pro.show', $project), route('pro.update', $project), ['name' => 'Proyek Dari A'], ['name' => 'Proyek Dari B'], fn () => Project::find($project->id)->name];
        case 'project quota':
            $project = ProjectFixtures::active();
            $position = ProjectFixtures::position();
            $base = ['position_id' => $position, 'effective_from' => $day(3)];

            return [ProjectFixtures::manager(), route('pro.show', [$project, 'tab' => 'quotas']), route('pro.quotas.store', $project), $base + ['quota' => 3], $base + ['quota' => 9], fn () => ProjectQuota::query()->pluck('quota')->all()];
        case 'site':
            $site = SiteFixtures::draft();

            return [SiteFixtures::manager(), route('site.show', $site), route('site.update', $site), ['name' => 'Site Dari A'], ['name' => 'Site Dari B'], fn () => Site::find($site->id)->name];
        case 'region':
            $region = SiteFixtures::region('AAA');

            return [SiteFixtures::manager(), route('site.regions'), route('site.regions.update', $region), ['name' => 'Wilayah A', 'is_active' => '1'], ['name' => 'Wilayah B', 'is_active' => '1'], fn () => Region::find($region->id)->name];
        case 'geofence':
            $site = SiteFixtures::draft();

            return [SiteFixtures::manager(), route('site.show', [$site, 'tab' => 'location']), route('site.geofence', $site), SiteFixtures::fence(['radius_m' => 111]), SiteFixtures::fence(['radius_m' => 999]), fn () => SiteGeofence::query()->pluck('radius_m')->all()];
        case 'employee profile':
            $employee = EmployeeFixtures::active();

            return [EmployeeFixtures::hr(), route('emp.show', $employee), route('emp.profile', $employee), ['phone' => '0811111111'], ['phone' => '0822222222'], fn () => Employee::find($employee->id)->phone];
        case 'employee employment':
            $employee = EmployeeFixtures::active();
            [$unitA, $positionA] = EmployeeFixtures::org('AAA');
            [$unitB, $positionB] = EmployeeFixtures::org('BBB');

            return [EmployeeFixtures::hr(), route('emp.show', $employee), route('emp.employment', $employee), ['unit_id' => $unitA, 'position_id' => $positionA, 'effective_from' => $day(5)], ['unit_id' => $unitB, 'position_id' => $positionB, 'effective_from' => $day(6)], fn () => EmployeeEmployment::query()->where('employee_id', $employee->id)->count()];
        case 'organization unit':
            $unit = O::unit('UNIT');
            $base = ['is_active' => '1', 'effective_from' => $day(5)];

            return [O::hr(), route('org.units.show', $unit), route('org.units.update', $unit), $base + ['name' => 'Unit Dari A'], $base + ['name' => 'Unit Dari B'], fn () => OrgUnitVersion::query()->where('unit_id', $unit->id)->orderBy('version')->pluck('name')->all()];
        case 'organization position':
            $unit = O::unit('UNIT');
            $position = O::position('POS1', $unit->id);
            $base = ['unit_id' => $unit->id, 'level' => 3, 'is_active' => '1', 'effective_from' => $day(5)];

            return [O::hr(), route('org.positions.show', $position), route('org.positions.update', $position), $base + ['name' => 'Jabatan A'], $base + ['name' => 'Jabatan B'], fn () => OrgPositionVersion::query()->where('position_id', $position->id)->orderBy('version')->pluck('name')->all()];
        case 'organization supervisor':
            $subject = User::factory()->create(['email' => 'bawahan@example.test']);
            User::factory()->create(['email' => 'atasan.a@example.test']);
            User::factory()->create(['email' => 'atasan.b@example.test']);
            $base = ['subject_email' => $subject->email, 'effective_from' => $day(5)];

            return [O::hr(), route('org.index', ['tab' => 'supervisors']), route('org.supervisors.store'), $base + ['supervisor_email' => 'atasan.a@example.test'], $base + ['supervisor_email' => 'atasan.b@example.test'], fn () => OrgSupervisorLink::query()->pluck('supervisor_user_id')->all()];
        case 'placement end date':
            $row = A::place();

            return [A::manager(), route('asn.show', $row), route('asn.end', $row), ['end_date' => A::day(40), 'reason' => 'Oleh A'], ['end_date' => A::day(60), 'reason' => 'Oleh B'], fn () => $row->fresh()->end_date->toDateString()];
        case 'placement transfer':
            $row = A::place();
            $to = A::slot();
            $other = A::slot();
            $form = fn (array $slot, int $start) => ['slot' => $slot['project']->id.':'.$slot['site']->id, 'position_id' => $slot['position'], 'location_mode' => 'site', 'start_date' => A::day($start), 'end_date' => A::day(80), 'reason' => 'Rotasi'];

            return [A::manager(), route('asn.mutate.form', $row), route('asn.mutate', $row), $form($to, 20), $form($other, 10), fn () => $row->fresh()->end_date->toDateString()];
        case 'shift entry':
            $row = A::place();
            [$first, $second] = [ShiftFixtures::template(), ShiftFixtures::night()];
            $date = A::day(3);
            $form = fn (int $template) => ['employee_id' => $row->employee_id, 'assignment_id' => $row->id, 'work_date' => $date, 'kind' => 'shift', 'template_id' => $template];
            $user = O::user(['SHF.view', 'SHF.correct']);

            return [$user, route('shf.entry', ['employee' => $row->employee_id, 'date' => $date]), route('shf.entry.save'), $form($first->id), $form($second->id), fn () => ShiftEntry::query()->pluck('shift_code')->all()];
        case 'shift template':
            $template = ShiftFixtures::template();

            return [O::user(['SHF.view', 'SHF.configure']), route('shf.templates'), route('shf.templates.update', $template), ['name' => 'Template A'], ['name' => 'Template B'], fn () => $template->fresh()->name];
        case 'shift pattern':
            $pattern = app(SaveShiftPattern::class)->handle(ShiftFixtures::admin(), null, ['code' => 'ROTUX', 'name' => 'Pola', 'days' => [null]], 'ux-p');

            return [O::user(['SHF.view', 'SHF.configure']), route('shf.patterns'), route('shf.patterns.update', $pattern), ['name' => 'Pola A', 'days' => 'OFF'], ['name' => 'Pola B', 'days' => 'OFF,OFF'], fn () => $pattern->fresh()->name];
        case 'shift exception':
            $exception = app(SaveCalendarException::class)->handle(ShiftFixtures::admin(), null, ['date' => $day(4), 'name' => 'Libur'], 'ux-h');

            return [O::user(['SHF.view', 'SHF.configure']), route('shf.patterns'), route('shf.exceptions.update', $exception), ['date' => $day(4), 'name' => 'Libur A'], ['date' => $day(5), 'name' => 'Libur B'], fn () => $exception->fresh()->name];
        case 'attendance policy':
            $site = SiteFixtures::active();
            $base = ['site_id' => $site->id, 'effective_from' => $day(3)];

            return [AttendanceFixtures::admin(), route('att.policies'), route('att.policies.store'), $base + ['selfie_required' => 1, 'reason' => 'Oleh A'], $base + ['selfie_required' => 0, 'reason' => 'Oleh B'], fn () => AttendancePolicy::query()->pluck('reason')->all()];
        case 'leave type':
            $type = LeaveFixtures::type();

            return [LeaveFixtures::hr(), route('lev.types'), route('lev.types.update', $type), ['name' => 'Jenis A', 'uses_balance' => 1], ['name' => 'Jenis B', 'uses_balance' => 1], fn () => $type->fresh()->name];
        case 'leave balance':
            $worker = ['employee' => EmployeeFixtures::active()];
            $balance = LeaveFixtures::balance($worker, LeaveFixtures::type(), 5);

            return [LeaveFixtures::hr(), route('lev.balances'), route('lev.balances.adjust', $balance), ['days' => 1, 'reason' => 'Oleh A'], ['days' => 2, 'reason' => 'Oleh B'], fn () => LeaveBalanceEntry::query()->pluck('reason')->all()];
        case 'overtime verification':
            Carbon::setTestNow(Carbon::parse(now('Asia/Jakarta')->toDateString().' 12:00', 'Asia/Jakarta')->utc());
            (new OvertimeSeeder)->run();
            Storage::fake('overtime');
            $worker = OvertimeFixtures::worker();
            ShiftFixtures::published($worker['placement'], 0, null, ['kind' => 'off']);
            $request = OvertimeFixtures::approved($worker, 0, '00:00', '23:59');
            OvertimeFixtures::realize($request, $worker['user'], ['start_time' => '09:00', 'end_time' => '10:00', 'evidence' => AttendanceFixtures::selfie()]);

            return [OvertimeFixtures::supervisor(), route('ovt.show', $request), route('ovt.verify', $request), ['decision' => 'verify', 'extra_minutes' => 0, 'note' => 'Oleh A'], ['decision' => 'decline', 'note' => 'Oleh B'], fn () => OvertimeRequest::query()->pluck('verification_note')->all()];
        case 'form draft':
            $template = FormFixtures::template();

            return [FormFixtures::admin(), route('frm.show', $template), route('frm.draft.update', $template), ['name' => 'Nama A'], ['name' => 'Nama B'], fn () => $template->fresh()->draft()->name];
        case 'form field':
            $template = FormFixtures::template();
            $field = FormFixtures::field($template);

            return [FormFixtures::admin(), route('frm.fields.edit', [$template, $field]), route('frm.fields.update', [$template, $field]), ['type' => 'text', 'label' => 'Label A'], ['type' => 'text', 'label' => 'Label B'], fn () => $field->fresh()->label];
        case 'work report':
            (new WorkSeeder)->run();
            $worker = WorkFixtures::worker();
            $report = WorkFixtures::save($worker)['report'];

            return [$worker['user'], route('wrk.mine.show', $report), route('wrk.mine.update', $report), ['answers' => ['catatan' => 'Oleh A'], 'intent' => 'save'], ['answers' => ['catatan' => 'Oleh B'], 'intent' => 'save'], fn () => $report->fresh()->current()->answers['catatan']];
        case 'kpi indicator':
            $template = KpiFixtures::draftTemplate();
            $indicator = $template->draft()->indicators->first();
            $form = fn (string $name) => ['name' => $name, 'weight' => '100', 'direction' => 'higher', 'source' => 'manual'];

            return [KpiFixtures::admin(), route('kpi.indicators.edit', [$template, $indicator]), route('kpi.indicators.update', [$template, $indicator]), $form('Nama A'), $form('Nama B'), fn () => $indicator->fresh()->name];
        case 'kpi target':
            (new KpiSeeder)->run();
            $assessment = KpiFixtures::assign(['employee' => A::employee()], KpiFixtures::template());
            $action = route('kpi.target', [$assessment, KpiFixtures::indicatorOf($assessment)]);
            $form = fn (string $value) => ['value' => $value, 'effective_from' => '2026-11-01', 'reason' => 'Ubah'];

            return [KpiFixtures::admin(), route('kpi.show', $assessment), $action, $form('150'), $form('175'), fn () => KpiTarget::query()->pluck('value')->all()];
        case 'performance review':
            (new KpiSeeder)->run();
            (new PerformanceSeeder)->run();
            $worker = ['employee' => A::employee()];
            $assessment = KpiFixtures::assign($worker, KpiFixtures::template());
            Carbon::setTestNow('2026-12-01 01:00:00');
            PerformanceFixtures::finalise($assessment, 80);
            $review = PerformanceFixtures::create([$assessment->fresh()]);
            PerformanceFixtures::submit($review);
            $form = fn (string $reason) => ['manual_reason' => $reason, 'intent' => 'save'];

            return [PerformanceFixtures::supervisor(), route('per.show', $review), route('per.assess', $review), $form('Oleh A'), $form('Oleh B'), fn () => $review->current()->manual_reason];
        default: // manpower request
            $slot = ManpowerFixtures::slot(10);
            $creator = ManpowerFixtures::manager();
            $request = ManpowerFixtures::draft($slot, [], $creator);
            $form = fn (int $quantity) => ['slot' => $slot['project']->id.':'.$slot['site']->id, 'position_id' => $slot['position'], 'quantity' => $quantity, 'target_date' => A::day(7), 'reason' => 'Ubah'];

            return [$creator, route('man.show', $request), route('man.update', $request), $form(3), $form(5), fn () => $request->fresh()->quantity];
    }
}

it('rejects the second save made from an old version of the form, and a save without a version', function (string $name) {
    [$user, $page, $action, $first, $second, $state] = staleCase($name);
    $version = formVersion($this, $user, $page, $action);

    $this->actingAs($user)->post($action, $first + ['version' => $version, 'key' => 'a-'.uniqid()])->assertSessionHas('feedback.type', 'success');
    $afterFirst = $state();

    $this->actingAs($user)->from($page)->post($action, $second + ['version' => $version, 'key' => 'b-'.uniqid()])->assertSessionHasErrors('version')->assertRedirect();
    expect($state())->toBe($afterFirst);

    $this->actingAs($user)->from($page)->post($action, $second + ['key' => 'c-'.uniqid()])->assertSessionHasErrors('version');
    expect($state())->toBe($afterFirst);
})->with(['client', 'client contact', 'project', 'project quota', 'site', 'region', 'geofence', 'employee profile', 'employee employment',
    'organization unit', 'organization position', 'organization supervisor', 'placement end date', 'placement transfer', 'manpower request', 'shift entry', 'shift template', 'shift pattern', 'shift exception', 'attendance policy', 'leave type', 'leave balance', 'overtime verification', 'form draft', 'form field', 'work report', 'kpi indicator', 'kpi target', 'performance review']);

it('shows the latest data after a conflict instead of the stale input', function () {
    $site = SiteFixtures::draft(null, ['name' => 'Nama Awal']);
    $user = SiteFixtures::manager();
    $old = formVersion($this, $user, route('site.show', $site), route('site.update', $site));
    $this->actingAs($user)->post(route('site.update', $site), ['name' => 'Nama Dari A', 'version' => $old, 'key' => 'a1']);

    $this->actingAs($user)->from(route('site.show', $site))->followingRedirects()->post(route('site.update', $site), ['name' => 'Nama Usang', 'version' => $old, 'key' => 'b1'])
        ->assertSee(__('common.errors.stale'))->assertSee('Nama Dari A')->assertDontSee('Nama Usang');
});
