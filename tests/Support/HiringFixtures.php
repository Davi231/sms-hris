<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assessment\Database\Seeders\AssessmentSeeder;
use App\Modules\Career\Models\Application;
use App\Modules\Contract\Actions\GenerateContracts;
use App\Modules\Contract\Actions\ProgressContract;
use App\Modules\Contract\Actions\SaveContractTemplate;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\Actions\SubmitContractTemplate;
use App\Modules\Contract\Database\Seeders\ContractSeeder;
use App\Modules\Contract\Models\Contract;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Database\Seeders\OnboardingSeeder;
use App\Modules\Recruitment\Actions\HireCandidate;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Actions\SaveOffer;
use App\Modules\Recruitment\Actions\SubmitOffer;
use App\Modules\Recruitment\Models\Offer;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Facades\Storage;

/** Pembantu test Fase 4 (ATS, ASM, CTR, ONB). Waktu bawaan test 2026-11-02 07.30 WIB. */
final class HiringFixtures
{
    public static function boot(): void
    {
        CareerFixtures::boot();
        (new AssessmentSeeder)->run();
        (new ContractSeeder)->run();
        (new OnboardingSeeder)->run();
        Storage::fake('contract');
    }

    public static function recruiter(): User
    {
        return OrgFixtures::user(['ATS.view', 'ATS.screen', 'ATS.schedule', 'ATS.create', 'ATS.update', 'ATS.submit', 'CAR.view', 'CAR.download', 'ASM.view', 'ASM.create', 'ASM.update']);
    }

    public static function manager(): User
    {
        return OrgFixtures::user(['ATS.view', 'ATS.approve', 'ASM.view', 'ASM.approve', 'ASM.review']);
    }

    public static function evaluator(): User
    {
        return OrgFixtures::user(['ASM.view', 'ASM.submit']);
    }

    /** @param list<string> $permissions */
    private static function withFields(array $permissions, bool $fields): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('ctr-'.$user->id, ['PORTAL.management', ...$permissions], $fields ? ['employee.salary' => 'view', 'employee.nik' => 'view'] : []), [['company']]);

        return $user;
    }

    public static function hr(bool $fields = true): User
    {
        return self::withFields(['CTR.view', 'CTR.create', 'CTR.update', 'CTR.submit', 'CTR.download', 'ONB.view', 'ONB.create', 'ONB.update'], $fields);
    }

    public static function hrManager(bool $fields = true): User
    {
        return self::withFields(['CTR.view', 'CTR.approve', 'CTR.download', 'ONB.view', 'ONB.approve'], $fields);
    }

    public static function decide(string $type, int $subjectId, User $actor, string $decision = 'approve'): void
    {
        $approval = ApprovalRequest::where('transaction_type', $type)->where('subject_id', $subjectId)->where('status', 'in_review')->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor, $decision, $decision === 'approve' ? null : 'Perbaiki', 'hd-'.uniqid());
    }

    public static function offered(Application $application): Offer
    {
        $recruiter = self::recruiter();
        $offer = app(SaveOffer::class)->handle($recruiter, $application, ['position_title' => 'Petugas', 'start_date' => '2026-11-02', 'expires_on' => '2026-11-10'], 'o-'.uniqid());
        app(SubmitOffer::class)->handle($recruiter, $offer, 'os-'.uniqid());
        self::decide('ats.offer', $offer->id, self::manager());

        return $offer->fresh();
    }

    public static function accepted(Application $application): Offer
    {
        $offer = self::offered($application);
        app(RespondOffer::class)->handle($application->user, $offer, 'accept', null, 'or-'.uniqid());

        return $offer->fresh();
    }

    public static function hire(Application $application, ?User $actor = null, array $data = []): ?Employee
    {
        return app(HireCandidate::class)->handle($actor ?? self::manager(), $application->fresh(), $data, 'hh-'.uniqid());
    }

    public static function template(string $body = "PERJANJIAN KERJA\nNomor: {{contract.number}}\nNama: {{employee.name}}\nJabatan: {{position.name}}\nGaji: {{salary.amount}}\nMulai: {{contract.start_date}}"): ContractTemplate
    {
        $hr = self::hr();
        $version = app(SaveContractTemplate::class)->handle($hr, null, ['code' => 'PKWT'.random_int(100, 99999), 'name' => 'PKWT Contoh', 'type' => 'pkwt', 'body' => $body], 't-'.uniqid());
        app(SubmitContractTemplate::class)->handle($hr, $version, 'ts-'.uniqid());
        self::decide('ctr.template', $version->id, self::hrManager());

        return $version->template->fresh();
    }

    public static function generate(Employee $employee, ?ContractTemplate $template = null, array $data = [], ?User $actor = null): ?Contract
    {
        return app(GenerateContracts::class)->handle($actor ?? self::hr(), $data + ['template_id' => ($template ?? self::template())->id, 'employee_ids' => [$employee->id], 'start_date' => '2026-11-02', 'end_date' => '2026-11-30', 'salary' => '5000000'], 'g-'.uniqid());
    }

    public static function approved(Employee $employee, array $data = []): Contract
    {
        $contract = self::generate($employee, data: $data);
        app(SubmitContract::class)->handle(self::hr(), $contract, 'cs-'.uniqid());
        self::decide('ctr.contract', $contract->id, self::hrManager());

        return $contract->fresh();
    }

    public static function step(Contract $contract, string $step, array $data = [], ?User $actor = null): ?Contract
    {
        return app(ProgressContract::class)->handle($actor ?? self::hr(), $contract->fresh(), $step, $data, 'st-'.uniqid());
    }

    public static function signed(Contract $contract): Contract
    {
        self::step($contract, 'send');

        return self::step($contract, 'sign', ['signed_on' => '2026-11-02', 'evidence' => AttendanceFixtures::selfie()]);
    }
}
