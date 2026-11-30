<?php

namespace Tests\Concurrency\Scenarios;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Actions\SaveParameterDraft;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Site\Models\SiteGeofence;
use Tests\Concurrency\Race;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\EmployeeFixtures as E;
use Tests\Support\ManpowerFixtures as M;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ProjectFixtures;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\SiteFixtures;

/** Skenario Fase 0 dan 1: CFG, ORG, EMP, PRO, SITE, ASN, MAN, dan jadwal dasar. Tiap skenario mengembalikan [lulus, hasil proses, keadaan]. */
final class Foundation
{
    public function __construct(private readonly Race $race) {}

    /**
     * Persetujuan atas satu perubahan berjalan, lalu simpanan baru untuk induk yang sama masuk. Keduanya harus selesai tanpa galat server;
     * persetujuannya berhasil.
     *
     * @param  array<string, mixed>  $save
     * @return array{bool, list<array<string, mixed>>, string}
     */
    private function approveWhileSaving(string $subject, int $id, string $table, User $approver, array $save): array
    {
        $approval = ApprovalRequest::where('subject_type', $subject)->where('subject_id', $id)->sole();
        $r = $this->race->run([
            ['op' => 'decide', 'delay_after' => $table, 'approval' => $approval->id, 'user' => $approver->id, 'decision' => 'approve'],
            ['wait' => 200000] + $save,
        ]);
        $status = $approval->fresh()->getAttribute('status');

        return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && $status === 'approved', $r, "persetujuan {$status}"];
    }

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    public function all(): array
    {
        $unitDraft = function (): array {
            $hr = O::hr();

            return [$hr, O::unitDraft($hr, ['code' => 'U'.random_int(1000, 999999), 'name' => 'Unit Uji', 'parent_unit_id' => null])];
        };
        $submit = fn (array $draft, array $more = []) => $more + ['op' => 'org-submit', 'delay_after' => 'approval_requests', 'user' => $draft[0]->id, 'model' => OrgUnitVersion::class, 'change' => $draft[1]->id];
        $openApprovals = fn (int $change) => ApprovalRequest::where('subject_type', OrgUnitVersion::class)->where('subject_id', $change)->where('status', 'in_review')->count();

        return [
            'F1 ORG: dua perubahan unit berbeda diajukan bersamaan' => function () use ($unitDraft, $submit, $openApprovals) {
                [$a, $b] = [$unitDraft(), $unitDraft()];
                $r = $this->race->run([$submit($a), $submit($b)]);
                $count = $openApprovals($a[1]->id) + $openApprovals($b[1]->id);

                return [$this->race->allOk($r) && $count === 2, $r, "persetujuan terbuka {$count}"];
            },
            'F1 APR: transaksi yang sama diajukan dua kali bersamaan' => function () use ($unitDraft, $submit, $openApprovals) {
                $draft = $unitDraft();
                $r = $this->race->run([$submit($draft), $submit($draft)]);
                $count = $openApprovals($draft[1]->id);

                return [$this->race->oneWins($r) && $count === 1, $r, "persetujuan terbuka {$count}"];
            },
            'F1 APR: menyetujui satu perubahan saat perubahan lain diajukan' => function () use ($unitDraft, $submit) {
                [$a, $b] = [$unitDraft(), $unitDraft()];
                $this->race->run([$submit($a)]);
                $approval = ApprovalRequest::where('subject_type', OrgUnitVersion::class)->where('subject_id', $a[1]->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'wait' => 200000, 'delay_after' => 'org_unit_versions', 'approval' => $approval->id, 'user' => O::manager()->id, 'decision' => 'approve'],
                    $submit($b),
                ]);

                return [$this->race->allOk($r), $r, 'status lama '.$approval->fresh()->getAttribute('status')];
            },
            'F1 ORG: dua simpanan atasan untuk orang yang sama bersamaan' => function () {
                $subject = User::factory()->create();
                $job = fn () => ['op' => 'supervisor', 'delay_after' => 'org_supervisor_links', 'user' => O::hr()->id,
                    'data' => ['subject_user_id' => $subject->id, 'supervisor_user_id' => User::factory()->create()->id, 'effective_from' => O::today()]];
                $r = $this->race->run([$job(), $job()]);
                $count = OrgSupervisorLink::where('subject_user_id', $subject->id)->count();

                return [$this->race->noServerError($r) && $count === 1, $r, "draf atasan {$count}"];
            },
            'F1 ORG: menyetujui atasan saat atasan orang yang sama disimpan lagi' => function () {
                $subject = User::factory()->create();
                $hr = O::hr();
                $link = O::supervisorDraft($hr, $subject->id, User::factory()->create()->id);
                app(SubmitOrgChange::class)->handle($hr, $link, 'prep-'.uniqid());
                $approval = ApprovalRequest::where('subject_type', OrgSupervisorLink::class)->where('subject_id', $link->id)->sole();
                $r = $this->race->run([
                    ['op' => 'decide', 'wait' => 200000, 'delay_after' => 'org_supervisor_links', 'approval' => $approval->id, 'user' => O::manager()->id, 'decision' => 'approve'],
                    ['op' => 'supervisor', 'delay_after' => 'users', 'user' => O::hr()->id, 'data' => ['subject_user_id' => $subject->id, 'supervisor_user_id' => User::factory()->create()->id, 'effective_from' => O::today()]],
                ]);
                $open = OrgSupervisorLink::where('subject_user_id', $subject->id)->whereIn('status', ['draft', 'in_review', 'returned'])->count();

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && $open <= 1, $r, "atasan terbuka {$open}"];
            },
            'F1 ORG: menyetujui atasan milik pengaju saat atasannya disimpan lagi' => function () {
                $hr = O::hr(); // pengaju mengubah atasannya sendiri: notifikasi persetujuan merujuk pengguna yang sama
                $link = O::supervisorDraft($hr, $hr->id, User::factory()->create()->id);
                app(SubmitOrgChange::class)->handle($hr, $link, 'prep-'.uniqid());

                return $this->approveWhileSaving(OrgSupervisorLink::class, $link->id, 'org_supervisor_links', O::manager(),
                    ['op' => 'supervisor', 'delay_after' => 'users', 'user' => O::hr()->id, 'data' => ['subject_user_id' => $hr->id, 'supervisor_user_id' => User::factory()->create()->id, 'effective_from' => O::today()]]);
            },
            'F1 ORG: mengajukan perubahan unit saat unit yang sama disimpan lagi' => function () {
                $unit = O::unit('U'.random_int(1000, 999999));
                $change = fn (string $name) => ['code' => $unit->code, 'name' => $name, 'parent_unit_id' => null, 'type' => 'department', 'effective_from' => O::today(1)];
                $hr = O::hr();
                $draft = O::unitDraft($hr, $change('Nama Satu'), $unit);
                $r = $this->race->run([
                    ['op' => 'org-submit', 'delay_after' => 'org_unit_versions', 'user' => $hr->id, 'model' => OrgUnitVersion::class, 'change' => $draft->id],
                    ['op' => 'unit-save', 'wait' => 200000, 'delay_after' => 'org_units', 'user' => O::hr()->id, 'unit' => $unit->id, 'data' => $change('Nama Dua')],
                ]);

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok', $r, 'status '.$draft->fresh()->getAttribute('status')];
            },
            'F1 ORG: menyetujui perubahan unit saat unit yang sama disimpan lagi' => function () {
                $unit = O::unit('U'.random_int(1000, 999999));
                $change = fn (string $name) => ['code' => $unit->code, 'name' => $name, 'parent_unit_id' => null, 'type' => 'department', 'effective_from' => O::today(1)];
                $hr = O::hr();
                $draft = O::unitDraft($hr, $change('Nama Satu'), $unit);
                app(SubmitOrgChange::class)->handle($hr, $draft, 'prep-'.uniqid());

                return $this->approveWhileSaving(OrgUnitVersion::class, $draft->id, 'org_unit_versions', O::manager(),
                    ['op' => 'unit-save', 'delay_after' => 'org_units', 'user' => O::hr()->id, 'unit' => $unit->id, 'data' => $change('Nama Dua')]);
            },
            'F1 ORG: menyetujui perubahan jabatan saat jabatan yang sama disimpan lagi' => function () {
                $unit = O::unit('U'.random_int(1000, 999999));
                $position = O::position('P'.random_int(1000, 999999), $unit->id);
                $change = fn (string $name) => ['code' => $position->code, 'name' => $name, 'unit_id' => $unit->id, 'effective_from' => O::today(1)];
                $hr = O::hr();
                $draft = O::positionDraft($hr, $change('Jabatan Satu'), $position);
                app(SubmitOrgChange::class)->handle($hr, $draft, 'prep-'.uniqid());

                return $this->approveWhileSaving(OrgPositionVersion::class, $draft->id, 'org_position_versions', O::manager(),
                    ['op' => 'position-save', 'delay_after' => 'org_positions', 'user' => O::hr()->id, 'position' => $position->id, 'data' => $change('Jabatan Dua')]);
            },
            'F1 PRO: menyetujui kuota saat kuota slot yang sama disimpan lagi' => function () {
                $slot = P::slot();
                $creator = ProjectFixtures::manager();
                $draft = app(SaveQuota::class)->handle($creator, $slot['project'], $slot['position'], $slot['site']->id, 3, O::today(), null, 'prep-'.uniqid());
                app(SubmitQuota::class)->handle($creator, $draft, 'prep-'.uniqid());

                return $this->approveWhileSaving(ProjectQuota::class, $draft->id, 'project_quotas', ProjectFixtures::reviewer(),
                    ['op' => 'quota', 'delay_after' => 'projects', 'user' => ProjectFixtures::manager()->id, 'project' => $slot['project']->id, 'position' => $slot['position'], 'site' => $slot['site']->id, 'quota' => 5, 'from' => O::today(1)]);
            },
            'F1 CFG: memvalidasi parameter saat draf parameter yang sama disimpan lagi' => function () {
                $key = 'att.late_tolerance_minutes';
                SystemParameter::where('key', $key)->whereIn('status', ['draft', 'validated'])->delete();
                $draft = app(SaveParameterDraft::class)->handle(O::user(['CFG.configure']), $key, 5, O::today(1), 'Uji', 'prep-'.uniqid());
                $r = $this->race->run([
                    ['op' => 'parameter-validate', 'delay_after' => 'system_parameters', 'user' => O::user(['CFG.configure'])->id, 'parameter' => $draft->id],
                    ['op' => 'parameter', 'wait' => 200000, 'delay_after' => 'system_parameters', 'user' => O::user(['CFG.configure'])->id, 'parameter' => $key, 'value' => 10, 'from' => O::today(1)],
                ]);
                $count = SystemParameter::where('key', $key)->whereIn('status', ['draft', 'validated'])->count();

                return [$this->race->noServerError($r) && $count === 1, $r, "draf terbuka {$count}"];
            },
            'F1 EMP: dua karyawan dibuat bersamaan' => function () {
                [$unit, $position] = E::org('U'.random_int(100, 999999));
                $before = Employee::count();
                $job = fn () => ['op' => 'employee-create', 'delay_after' => 'employee_counters', 'user' => E::hr()->id, 'employment' => ['unit_id' => $unit, 'position_id' => $position],
                    'data' => ['full_name' => 'Uji Bersamaan', 'nik' => E::nik(), 'birth_date' => '1995-04-12', 'join_date' => O::today()]];
                $r = $this->race->run([$job(), $job()]);
                $distinct = Employee::orderByDesc('id')->limit(2)->pluck('employee_number')->unique()->count();

                return [$this->race->allOk($r) && Employee::count() === $before + 2 && $distinct === 2, $r, 'karyawan baru '.(Employee::count() - $before)];
            },
            'F1 EMP: perubahan identitas dua karyawan diajukan bersamaan' => function () {
                $job = fn (Employee $e) => ['op' => 'employee-change', 'delay_after' => 'approval_requests', 'user' => E::hr()->id, 'employee' => $e->id, 'name' => 'Nama Baru'];
                $r = $this->race->run([$job(E::active()), $job(E::active())]);

                return [$this->race->allOk($r), $r, 'dua perubahan'];
            },
            'F1 EMP: perubahan identitas karyawan yang sama diajukan dua kali' => function () {
                $employee = E::active();
                $job = fn (string $name) => ['op' => 'employee-change', 'delay_after' => 'employee_changes', 'user' => E::hr()->id, 'employee' => $employee->id, 'name' => $name];
                $r = $this->race->run([$job('Nama Satu'), $job('Nama Dua')]);
                $count = ApprovalRequest::where('transaction_type', 'emp.identity')->where('status', 'in_review')->whereIn('subject_id', EmployeeChange::where('employee_id', $employee->id)->pluck('id'))->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "menunggu {$count}"];
            },
            'F1 PRO: dua simpanan kuota untuk slot yang sama bersamaan' => function () {
                $slot = P::slot();
                $job = fn (int $quota) => ['op' => 'quota', 'delay_after' => 'project_quotas', 'user' => ProjectFixtures::manager()->id, 'project' => $slot['project']->id, 'position' => $slot['position'], 'site' => $slot['site']->id, 'quota' => $quota, 'from' => O::today()];
                $r = $this->race->run([$job(3), $job(5)]);
                $count = ProjectQuota::where('project_id', $slot['project']->id)->count();

                return [$this->race->noServerError($r) && $count === 1, $r, "baris kuota {$count}"];
            },
            'F1 PRO: mengajukan kuota saat kuota slot yang sama disimpan lagi' => function () {
                $slot = P::slot();
                $creator = ProjectFixtures::manager();
                $draft = app(SaveQuota::class)->handle($creator, $slot['project'], $slot['position'], $slot['site']->id, 3, O::today(), null, 'prep-'.uniqid());
                $r = $this->race->run([
                    ['op' => 'quota-submit', 'delay_after' => 'project_quotas', 'user' => $creator->id, 'quota' => $draft->id],
                    ['op' => 'quota', 'wait' => 200000, 'delay_after' => 'projects', 'user' => ProjectFixtures::manager()->id, 'project' => $slot['project']->id, 'position' => $slot['position'], 'site' => $slot['site']->id, 'quota' => 5, 'from' => O::today()],
                ]);
                $open = ApprovalRequest::where('subject_type', ProjectQuota::class)->where('subject_id', $draft->id)->where('status', 'in_review')->count();

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && $open === 1, $r, "persetujuan terbuka {$open}"];
            },
            'F1 ASN: dua penempatan berebut sisa kuota terakhir' => function () {
                $slot = M::slot(1);
                $job = fn () => ['op' => 'place', 'delay_after' => 'assignments', 'user' => P::manager()->id, 'data' => P::data($slot, P::employee())];
                $r = $this->race->run([$job(), $job()]);
                $count = Assignment::where('project_id', $slot['project']->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "penempatan {$count}"];
            },
            'F1 ASN: karyawan yang sama ditempatkan dua kali bersamaan' => function () {
                $employee = P::employee();
                $job = fn () => ['op' => 'place', 'delay_after' => 'assignments', 'user' => P::manager()->id, 'data' => P::data(P::slot(), $employee)];
                $r = $this->race->run([$job(), $job()]);
                $count = Assignment::where('employee_id', $employee->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "penempatan {$count}"];
            },
            'F1 MAN: dua permintaan tenaga diajukan bersamaan' => function () {
                $job = function () {
                    $creator = M::submitter();

                    return ['op' => 'manpower-submit', 'delay_after' => 'approval_requests', 'user' => $creator->id, 'request' => M::draft(M::slot(5), [], $creator)->id];
                };
                $r = $this->race->run([$job(), $job()]);

                return [$this->race->allOk($r), $r, 'dua permintaan'];
            },
            'F1 SITE: dua geofence diterbitkan bersamaan untuk satu site' => function () {
                $site = SiteFixtures::draft();
                $job = fn (int $radius) => ['op' => 'geofence', 'delay_after' => 'site_geofences', 'user' => SiteFixtures::manager()->id, 'site' => $site->id, 'data' => ['radius_m' => $radius]];
                $r = $this->race->run([$job(100), $job(150)]);
                $rows = SiteGeofence::where('site_id', $site->id)->get();

                return [$this->race->noServerError($r) && $rows->pluck('version')->unique()->count() === $rows->count(), $r, 'versi '.$rows->count()];
            },
            'F1 CFG: dua draf untuk parameter yang sama bersamaan' => function () {
                $key = 'att.late_tolerance_minutes';
                SystemParameter::where('key', $key)->whereIn('status', ['draft', 'validated'])->delete(); // kosongkan sisa putaran sebelumnya
                $job = fn (int $value) => ['op' => 'parameter', 'delay_after' => 'system_parameters', 'user' => O::user(['CFG.configure'])->id, 'parameter' => $key, 'value' => $value, 'from' => O::today()];
                $r = $this->race->run([$job(5), $job(10)]);
                $count = SystemParameter::where('key', $key)->whereIn('status', ['draft', 'validated'])->count();

                return [$this->race->noServerError($r) && $count === 1, $r, "draf terbuka {$count}"];
            },
            'F1 SHF: hari libur yang sama dibuat dua kali bersamaan' => function () {
                static $day = 30;
                $date = S::day($day++);
                $job = fn () => ['op' => 'calendar', 'delay_after' => 'shift_calendar_exceptions', 'user' => S::admin()->id, 'data' => ['site_id' => null, 'date' => $date, 'name' => 'Libur Uji']];
                $r = $this->race->run([$job(), $job()]);
                $count = ShiftCalendarException::whereDate('date', $date)->where('status', 'active')->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "hari libur {$count}"];
            },
            'F1 SHF: jadwal dua karyawan disimpan bersamaan' => function () {
                $job = function () {
                    $placement = S::placed();

                    return ['op' => 'shift-draft', 'delay_after' => 'shift_entries', 'user' => S::admin()->id,
                        'data' => ['employee_id' => $placement->employee_id, 'assignment_id' => $placement->id, 'work_date' => S::day(1), 'kind' => 'shift', 'template_id' => S::template()->id, 'note' => null]];
                };
                $r = $this->race->run([$job(), $job()]);

                return [$this->race->allOk($r) && ShiftEntry::count() >= 2, $r, 'dua jadwal'];
            },
        ];
    }
}
