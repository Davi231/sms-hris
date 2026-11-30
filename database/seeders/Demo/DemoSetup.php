<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Assessment\Database\Seeders\AssessmentSeeder;
use App\Modules\Asset\Actions\AdjustStock;
use App\Modules\Asset\Actions\HandOverAsset;
use App\Modules\Asset\Actions\SaveAsset;
use App\Modules\Assignment\Actions\PlaceEmployee;
use App\Modules\Attendance\Database\Seeders\AttendanceSeeder;
use App\Modules\Audit\Database\Seeders\AuditSeeder;
use App\Modules\Benefit\Actions\SaveBenefitProgram;
use App\Modules\Benefit\Actions\SaveEnrollment;
use App\Modules\Billing\Actions\SaveRate;
use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Client\Actions\ActivateClient;
use App\Modules\Client\Actions\SaveClient;
use App\Modules\Client\Actions\SaveClientContact;
use App\Modules\Client\Database\Seeders\ClientSeeder;
use App\Modules\Contract\Actions\GenerateContracts;
use App\Modules\Contract\Actions\ProgressContract;
use App\Modules\Contract\Actions\SaveContractTemplate;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\Actions\SubmitContractTemplate;
use App\Modules\Contract\Database\Seeders\ContractSeeder;
use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Employee\Actions\ActivateEmployee;
use App\Modules\Employee\Actions\CreateEmployee;
use App\Modules\Employee\Actions\SubmitSensitiveChange;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Employee\Database\Seeders\EmployeeSeeder;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Actions\AssignFormTemplate;
use App\Modules\Form\Actions\CreateFormTemplate;
use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Helpdesk\Database\Seeders\HelpdeskSeeder;
use App\Modules\Kpi\Actions\ActivateKpiVersion;
use App\Modules\Kpi\Actions\AssignKpi;
use App\Modules\Kpi\Actions\CreateKpiTemplate;
use App\Modules\Kpi\Actions\SaveKpiIndicator;
use App\Modules\Kpi\Database\Seeders\KpiSeeder;
use App\Modules\Leave\Actions\GrantLeaveBalance;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Database\Seeders\LeaveSeeder;
use App\Modules\Manpower\Database\Seeders\ManpowerSeeder;
use App\Modules\Offboarding\Database\Seeders\OffboardingSeeder;
use App\Modules\Onboarding\Database\Seeders\OnboardingSeeder;
use App\Modules\Organization\Actions\SavePositionChange;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Database\Seeders\OrgSeeder;
use App\Modules\Overtime\Database\Seeders\OvertimeSeeder;
use App\Modules\Payroll\Actions\SaveSalaryStructure;
use App\Modules\Payroll\Database\Seeders\PayrollSeeder;
use App\Modules\Performance\Database\Seeders\PerformanceSeeder;
use App\Modules\Project\Actions\LinkProjectSite;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Actions\SaveQuota;
use App\Modules\Project\Actions\SubmitProject;
use App\Modules\Project\Actions\SubmitQuota;
use App\Modules\Project\Database\Seeders\ProjectSeeder;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Support\AccessChange;
use App\Modules\Recruitment\Database\Seeders\RecruitmentSeeder;
use App\Modules\Reimbursement\Database\Seeders\ReimbursementSeeder;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Database\Seeders\ShiftSeeder;
use App\Modules\Site\Actions\ActivateSite;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\Actions\SaveSite;
use App\Modules\Tax\Actions\ActivateTaxRule;
use App\Modules\Tax\Actions\SaveTaxProfile;
use App\Modules\Tax\Actions\SaveTaxRule;
use App\Modules\Tax\Models\TaxRule;
use App\Modules\Training\Actions\SaveCourse;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use App\Support\Approval\ApprovalEngine;
use Database\Seeders\DevAccountSeeder;
use Database\Seeders\NotificationSeeder;

/** Master data, berlaku sejak sebelum awal riwayat: organisasi, karyawan, klien, proyek, site, jadwal, dan konfigurasi contoh tiap modul. */
final class DemoSetup
{
    private const POSITIONS = ['DEMO-LDR' => 'Komandan Regu (Demo)', 'DEMO-SEC' => 'Petugas Keamanan (Demo)', 'DEMO-CLN' => 'Petugas Kebersihan (Demo)'];

    private DevAccountSeeder $accounts;

    private int $unit;

    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $this->demo->at($this->demo->setupDay->toDateString(), '08:00');
        $this->baseline();
        $this->organization();
        $this->employees();
        $this->accounts();
        $this->project();
        $this->placements();
        $this->schedules();
        $this->leave();
        $this->contracts();
        $this->compensation();
        $this->performance();
        $this->services();
    }

    private function baseline(): void
    {
        foreach ([NotificationSeeder::class, AuditSeeder::class, OrgSeeder::class, EmployeeSeeder::class, ClientSeeder::class, ProjectSeeder::class, ManpowerSeeder::class,
            ShiftSeeder::class, AttendanceSeeder::class, LeaveSeeder::class, OvertimeSeeder::class, WorkSeeder::class, KpiSeeder::class, PerformanceSeeder::class, RecruitmentSeeder::class,
            BillingSeeder::class, OffboardingSeeder::class, ReimbursementSeeder::class, HelpdeskSeeder::class, PayrollSeeder::class, OnboardingSeeder::class, ContractSeeder::class, AssessmentSeeder::class] as $seeder) {
            app($seeder)->run();
        }

        // Workflow bawaan harus sudah berlaku pada awal riwayat demo.
        ApprovalWorkflow::query()->where('scope_type', 'company')->where('status', 'active')->whereDate('effective_from', '>', $this->demo->setupDay->toDateString())
            ->update(['effective_from' => $this->demo->setupDay->toDateString()]);
    }

    private function organization(): void
    {
        $from = $this->demo->setupDay->toDateString();
        $unit = app(SaveUnitChange::class)->handle($this->demo->maker, null, ['code' => 'DEMO-OPS', 'name' => 'Operasional (Demo)', 'type' => 'department', 'effective_from' => $from], $this->demo->key());
        $this->approveOrg($unit);
        $this->unit = $unit->unit->id;

        foreach (self::POSITIONS as $code => $name) {
            $version = app(SavePositionChange::class)->handle($this->demo->maker, null, ['code' => $code, 'name' => $name, 'unit_id' => $this->unit, 'level' => 3, 'effective_from' => $from], $this->demo->key());
            $this->approveOrg($version);
            $this->demo->positions[$code] = $version->position->id;
        }
    }

    private function approveOrg(mixed $change): void
    {
        $request = app(SubmitOrgChange::class)->handle($this->demo->maker, $change, $this->demo->key());
        app(ApprovalEngine::class)->decide($request, $this->demo->checker, 'approve', null, $this->demo->key());
    }

    private function employees(): void
    {
        $number = 0;

        foreach (DemoContext::PEOPLE as $username => [$name, $gender, $position]) {
            $number++;
            $employee = app(CreateEmployee::class)->handle($this->demo->maker, [
                'full_name' => $name, 'nik' => sprintf('99990000000000%02d', $number), 'birth_date' => sprintf('199%d-0%d-15', $number, $number), 'birth_place' => 'Jakarta',
                'gender' => $gender, 'phone' => '0812000000'.$number, 'address' => 'Jalan Contoh '.$number, 'join_date' => $this->demo->setupDay->toDateString(),
            ], ['unit_id' => $this->unit, 'position_id' => $this->demo->positions[$position], 'effective_from' => $this->demo->setupDay->toDateString()], $this->demo->key());
            app(ValidateEmployee::class)->handle($this->demo->maker, $employee, $this->demo->key());
            app(ActivateEmployee::class)->handle($this->demo->maker, $employee->fresh(), $this->demo->key());

            $request = app(SubmitSensitiveChange::class)->handle($this->demo->maker, $employee->fresh(), 'bank', ['bank_name' => 'Bank Contoh', 'account_number' => '90000000'.$number, 'account_holder' => $name], 'Data awal (demo)', $this->demo->key());
            app(ApprovalEngine::class)->decide($request, $this->demo->checker, 'approve', null, $this->demo->key());
            $this->demo->employees[$username] = $employee->fresh();
        }
    }

    private function accounts(): void
    {
        $this->accounts = app(DevAccountSeeder::class);

        if ($this->demo->console !== null) {
            $this->accounts->setCommand($this->demo->console);
        }

        $this->accounts->employeeId = $this->demo->employees['karyawan']->id;
        $this->accounts->withinDemo = true;
        $this->accounts->run();

        foreach (DemoContext::PEOPLE as $username => [$name]) {
            $user = $username === 'karyawan' ? User::query()->where('username', $username)->where('email', $username.'@sms-hris.test')->first() : $this->accounts->accountFor($username, 'employee', $name);

            if ($user === null) {
                throw new \RuntimeException("Username {$username} sudah dipakai akun lain; data demo dibatalkan.");
            }

            // `karyawan` bisa sudah terhubung ke karyawan lain oleh DevAccountSeeder sebelumnya: dipindah ke karyawan demo.
            Employee::query()->where('user_id', $user->id)->whereKeyNot($this->demo->employees[$username]->id)->get()->each->update(['user_id' => null]);
            $this->demo->employees[$username]->update(['user_id' => $user->id]);
            $user->forceFill(['name' => $name])->save();
            $this->demo->users[$username] = $user->fresh();
        }

        foreach (['pelamar' => 'Rina Amelia', 'pelamar2' => 'Rudi Hartono', 'pelamar3' => 'Sari Wulandari', 'pelamar4' => 'Tono Saputra'] as $username => $name) {
            $user = $this->accounts->accountFor($username, 'applicant', $name) ?? throw new \RuntimeException("Username {$username} sudah dipakai akun lain; data demo dibatalkan.");
            $this->demo->users[$username] = $user;
        }
    }

    private function project(): void
    {
        $from = $this->demo->setupDay->toDateString();
        $maker = $this->demo->maker;
        $client = app(SaveClient::class)->handle($maker, null, ['code' => DemoContext::CLIENT, 'name' => 'PT Demo Sejahtera', 'address' => 'Jalan Contoh Raya 10, Jakarta'], $this->demo->key());
        app(SaveClientContact::class)->handle($maker, $client, null, ['name' => 'Rina Kontak (Demo)', 'phone' => '021-5550000', 'email' => 'pic@demo-klien.test', 'is_primary' => true], $this->demo->key());
        $client = app(ActivateClient::class)->handle($maker, $client->fresh(), null, $this->demo->key());

        $service = ServiceType::query()->where('code', 'CLEANING_SERVICE')->value('id') ?? ServiceType::query()->orderBy('id')->value('id');
        $project = app(SaveProject::class)->handle($maker, null, ['code' => 'DEMO-PRJ', 'name' => 'Keamanan dan Kebersihan Gedung (Demo)', 'client_id' => $client->id, 'service_type_id' => $service, 'start_date' => $from, 'end_date' => $this->demo->day(365)], $this->demo->key());
        app(SubmitProject::class)->handle($maker, $project, $this->demo->key());
        $this->demo->approve($project);
        $this->demo->project = $project->fresh();

        $supervisor = User::query()->where('username', 'supervisor')->value('id');
        $site = app(SaveSite::class)->handle($maker, null, ['code' => DemoContext::SITE, 'name' => 'Gedung Demo Pusat', 'address' => 'Jalan Contoh Raya 10, Jakarta', 'timezone' => DemoContext::ZONE, 'pic_user_id' => $supervisor], $this->demo->key());
        $at = DemoContext::location();
        app(PublishGeofence::class)->handle($maker, $site->fresh(), ['mode' => 'fixed', 'latitude' => number_format($at['latitude'], 7, '.', ''), 'longitude' => number_format($at['longitude'], 7, '.', ''), 'radius_m' => $at['radius'], 'effective_from' => $from, 'reason' => 'Titik contoh untuk data demo'], $this->demo->key());
        app(ActivateSite::class)->handle($maker, $site->fresh(), 'Data demo', $this->demo->key());
        $this->demo->site = $site->fresh();
        app(LinkProjectSite::class)->handle($maker, $this->demo->project, $site->id, $this->demo->key());

        foreach ($this->demo->positions as $position) {
            $quota = app(SaveQuota::class)->handle($maker, $this->demo->project->fresh(), $position, $site->id, 10, $from, null, $this->demo->key());
            app(SubmitQuota::class)->handle($maker, $quota, $this->demo->key());
            $this->demo->approve($quota);
        }

        $this->clientAccount();
    }

    /** Akun klien harus melihat proyek demo, juga bila sebelumnya sudah diberi proyek lain. */
    private function clientAccount(): void
    {
        $client = $this->accounts->accountFor('klien', 'client_pic', 'Client PIC') ?? throw new \RuntimeException('Username klien sudah dipakai akun lain; data demo dibatalkan.');
        $assignment = RoleAssignment::query()->where('user_id', $client->id)->where('status', 'active')->firstOrFail();
        AssignmentScope::query()->firstOrCreate(['assignment_id' => $assignment->id, 'scope_type' => 'project', 'scope_ref' => $this->demo->project->id]);
        $this->demo->users['klien'] = $client;

        // Hak akun portal harus sudah berlaku sepanjang riwayat demo.
        $ids = array_map(fn (User $u) => $u->id, array_values($this->demo->users));
        RoleAssignment::query()->whereIn('user_id', $ids)->where('status', 'active')->whereDate('effective_from', '>', $this->demo->setupDay->toDateString())->get()
            ->each->update(['effective_from' => $this->demo->setupDay->toDateString()]);
        AccessChange::apply($ids, revokeSessions: false);
        $this->demo->users = array_map(fn (User $u) => $u->fresh(), $this->demo->users);
    }

    private function placements(): void
    {
        $supervisor = User::query()->where('username', 'supervisor')->value('id');

        foreach (DemoContext::PEOPLE as $username => $person) {
            $this->demo->placements[$username] = app(PlaceEmployee::class)->handle($this->demo->maker, [
                'employee_id' => $this->demo->employees[$username]->id, 'project_id' => $this->demo->project->id, 'site_id' => $this->demo->site->id, 'position_id' => $this->demo->positions[$person[2]],
                'supervisor_user_id' => $supervisor, 'location_mode' => 'site', 'start_date' => $this->demo->historyStart->toDateString(), 'end_date' => $this->demo->day(365),
            ], $this->demo->key());
        }
    }

    private function schedules(): void
    {
        foreach (DemoSchedule::TEMPLATES as $code => [$name, $start, $end, $break]) {
            app(SaveShiftTemplate::class)->handle($this->demo->maker, null, ['code' => $code, 'name' => $name, 'site_id' => $this->demo->site->id, 'start_time' => $start, 'end_time' => $end,
                'break_start' => $break, 'break_minutes' => 60, 'effective_from' => $this->demo->setupDay->toDateString(), 'reason' => null], $this->demo->key());
        }

        (new DemoSchedule($this->demo))->fill($this->demo->historyStart, $this->demo->today->addDays(30));
    }

    private function leave(): void
    {
        $type = app(SaveLeaveType::class)->handle($this->demo->maker, null, ['code' => 'DEMO-CT', 'name' => 'Cuti Tahunan (Demo)', 'uses_balance' => true, 'requires_attachment' => false, 'is_paid' => true], $this->demo->key());
        app(GrantLeaveBalance::class)->handle($this->demo->maker, ['employee_ids' => $this->employeeIds(), 'leave_type_id' => $type->id, 'period_start' => $this->demo->setupDay->toDateString(),
            'period_end' => $this->demo->day(365), 'days' => 12, 'reason' => 'Saldo contoh (demo)'], $this->demo->key());
    }

    private function contracts(): void
    {
        $maker = $this->demo->maker;
        $body = "PERJANJIAN KERJA (CONTOH)\nNomor: {{contract.number}}\nNama: {{employee.name}}\nJabatan: {{position.name}}\nGaji: {{salary.amount}}\nMulai: {{contract.start_date}}";
        $version = app(SaveContractTemplate::class)->handle($maker, null, ['code' => 'DEMO-PKWT', 'name' => 'PKWT Contoh (Demo)', 'type' => 'pkwt', 'body' => $body], $this->demo->key());
        app(SubmitContractTemplate::class)->handle($maker, $version, $this->demo->key());
        $this->demo->approve($version);

        foreach ($this->demo->employees as $employee) {
            $contract = app(GenerateContracts::class)->handle($maker, ['template_id' => $version->template->id, 'employee_ids' => [$employee->id], 'start_date' => $this->demo->historyStart->toDateString(),
                'end_date' => $this->demo->day(365), 'salary' => '4500000'], $this->demo->key());
            app(SubmitContract::class)->handle($maker, $contract, $this->demo->key());
            $this->demo->approve($contract);
            app(ProgressContract::class)->handle($maker, $contract->fresh(), 'send', [], $this->demo->key());
            app(ProgressContract::class)->handle($maker, $contract->fresh(), 'sign', ['signed_on' => $this->demo->setupDay->toDateString(), 'evidence' => $this->demo->pdf('kontrak bertanda tangan')], $this->demo->key());
        }
    }

    /** Gaji, pajak, benefit, dan tarif tagihan. Angka CONTOH, bukan tarif resmi (TODO-DEC-04). */
    private function compensation(): void
    {
        $maker = $this->demo->maker;
        $from = $this->demo->historyStart->toDateString();

        if (! TaxRule::query()->where('status', 'active')->exists()) {
            $rule = app(SaveTaxRule::class)->handle($maker, ['method' => 'flat_percent', 'percent' => '0', 'note' => 'CONTOH data demo, bukan tarif resmi', 'effective_from' => $from], $this->demo->key());
            app(ActivateTaxRule::class)->handle($this->demo->checker, $rule, $this->demo->key());
        }

        $program = app(SaveBenefitProgram::class)->handle($maker, ['code' => 'DEMO-BEN', 'name' => 'Program Contoh (bukan tarif resmi)', 'basis' => 'basic', 'effective_from' => $from, 'employee_percent' => '1', 'employer_percent' => '2'], $this->demo->key());

        foreach (array_values($this->demo->employees) as $i => $employee) {
            app(SaveSalaryStructure::class)->handle($maker, ['employee_number' => $employee->employee_number, 'effective_from' => $from,
                'components' => "GAJI | Gaji pokok | basic | 4500000 | ya\nMAKAN | Tunjangan makan | fixed | 500000 | ya", 'reason' => 'Contoh data demo'], $this->demo->key());
            app(SaveTaxProfile::class)->handle($maker, ['employee_number' => $employee->employee_number, 'tax_status' => 'CONTOH', 'tax_number' => sprintf('9999000000000%02d', $i + 1), 'effective_from' => $from], $this->demo->key());
            app(SaveEnrollment::class)->handle($maker, ['employee_number' => $employee->employee_number, 'program_id' => $program->id, 'status' => 'active', 'member_number' => sprintf('DEMO%05d', $i + 1), 'effective_from' => $from], $this->demo->key());
        }

        app(SaveRate::class)->handle($maker, $this->demo->project, ['unit' => 'person_month', 'rate' => '6000000', 'effective_from' => $from], $this->demo->key());
    }

    /** Formulir laporan kerja dan template KPI contoh (TODO-DEC-03). */
    private function performance(): void
    {
        $maker = $this->demo->maker;
        $from = $this->demo->setupDay->toDateString();
        $form = app(CreateFormTemplate::class)->handle($maker, ['code' => 'DEMO-LAP', 'name' => 'Laporan Harian (Demo)', 'description' => 'Contoh formulir laporan kerja'], $this->demo->key());

        foreach ([['type' => 'text', 'label' => 'Catatan', 'required' => true], ['type' => 'number', 'label' => 'Jumlah tamu', 'required' => true, 'min' => '0'],
            ['type' => 'photo', 'label' => 'Foto', 'required' => true, 'min_photos' => 1, 'max_photos' => 3]] as $field) {
            app(SaveFormField::class)->handle($maker, $form->fresh()->draft(), null, $field, $this->demo->key());
        }

        app(PublishFormVersion::class)->handle($this->demo->checker, $form->fresh()->draft(), ['effective_from' => $from, 'note' => 'Data demo'], $this->demo->key());
        app(AssignFormTemplate::class)->handle($maker, $form->fresh(), ['target_type' => 'project', 'target_id' => $this->demo->project->id, 'starts_on' => $this->demo->historyStart->toDateString(), 'ends_on' => null], $this->demo->key());

        $kpi = app(CreateKpiTemplate::class)->handle($maker, ['code' => 'DEMO-KPI', 'name' => 'KPI Contoh (Demo)'], $this->demo->key());

        foreach ([['Kedisiplinan', '60'], ['Kualitas layanan', '40']] as [$name, $weight]) {
            app(SaveKpiIndicator::class)->handle($maker, $kpi->fresh()->draft(), null, ['name' => $name, 'unit' => 'poin', 'weight' => $weight, 'direction' => 'higher', 'source' => 'manual', 'form_field' => null], $this->demo->key());
        }

        app(ActivateKpiVersion::class)->handle($maker, $kpi->fresh()->draft(), 'Data demo', $this->demo->key());
        $kpi = $kpi->fresh();
        $targets = $kpi->activeVersion()->indicators->mapWithKeys(fn ($i) => [$i->id => '100'])->all();

        foreach ([$this->demo->historyStart, $this->demo->monthStart()] as $month) {
            app(AssignKpi::class)->handle($maker, ['template_id' => $kpi->id, 'period' => $month->format('Y-m'), 'effective_from' => null, 'employee_ids' => $this->employeeIds(), 'targets' => $targets], $this->demo->key());
        }
    }

    private function services(): void
    {
        $maker = $this->demo->maker;
        $radio = app(SaveAsset::class)->handle($maker, ['code' => 'DEMO-HT-01', 'name' => 'Handy talkie (Demo)', 'type' => 'Radio', 'kind' => 'unit'], $this->demo->key());
        app(SaveAsset::class)->handle($maker, ['code' => 'DEMO-HT-02', 'name' => 'Handy talkie cadangan (Demo)', 'type' => 'Radio', 'kind' => 'unit'], $this->demo->key());
        $uniform = app(SaveAsset::class)->handle($maker, ['code' => 'DEMO-SRG', 'name' => 'Seragam (Demo)', 'type' => 'Seragam', 'kind' => 'consumable'], $this->demo->key());
        app(AdjustStock::class)->handle($maker, $uniform, '20', 'Pembelian contoh', $this->demo->key());
        app(HandOverAsset::class)->handle($maker, $radio->fresh(), ['employee_number' => $this->demo->employees['karyawan']->employee_number], $this->demo->key());

        foreach (['karyawan', 'karyawan2'] as $username) {
            app(HandOverAsset::class)->handle($maker, $uniform->fresh(), ['employee_number' => $this->demo->employees[$username]->employee_number, 'quantity' => 2], $this->demo->key());
        }

        app(SaveCourse::class)->handle($maker, ['code' => 'DEMO-TRN', 'name' => 'Pelatihan Dasar Keamanan (Demo)', 'provider' => 'Lembaga Contoh', 'valid_months' => '12', 'position_id' => $this->demo->positions['DEMO-SEC']], $this->demo->key());

        foreach (['karyawan' => 'KTP contoh', 'karyawan2' => 'Ijazah contoh'] as $username => $title) {
            app(UploadDocument::class)->handle($this->demo->checker, $this->demo->pdf($title), ['category' => 'identity', 'title' => $title, 'owner_user_id' => $this->demo->users[$username]->id], $this->demo->key());
        }
    }

    /** @return list<int> */
    private function employeeIds(): array
    {
        return array_values(array_map(fn (Employee $e) => $e->id, $this->demo->employees));
    }
}
