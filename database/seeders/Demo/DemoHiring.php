<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Assessment\Actions\AssignAssessment;
use App\Modules\Assessment\Actions\SaveAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentTemplate;
use App\Modules\Career\Actions\SaveProfile;
use App\Modules\Career\Actions\SubmitApplication;
use App\Modules\Career\Models\Application;
use App\Modules\Contract\Actions\GenerateContracts;
use App\Modules\Contract\Actions\SubmitContract;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Manpower\Actions\SaveManpowerRequest;
use App\Modules\Manpower\Actions\SubmitManpowerRequest;
use App\Modules\Onboarding\Actions\UpdateOnboardingItem;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Recruitment\Actions\DecideVacancy;
use App\Modules\Recruitment\Actions\HireCandidate;
use App\Modules\Recruitment\Actions\MoveCandidate;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Actions\SaveOffer;
use App\Modules\Recruitment\Actions\SaveVacancy;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitOffer;
use App\Modules\Recruitment\Actions\SubmitVacancy;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;

/**
 * Permintaan tenaga -> lowongan -> empat pelamar di tahap berbeda: baru melamar (penilaian ditugaskan), diwawancarai
 * (hasil penilaian menunggu), direkrut (onboarding berjalan, kontrak menunggu), dan ditawari (penawaran menunggu).
 * Ditambah satu permintaan tenaga yang masih menunggu persetujuan.
 */
final class DemoHiring
{
    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $vacancy = $this->vacancy();
        $this->demo->at($this->demo->day(-8));
        [$new, $interview, $hired, $offered] = array_map(fn (string $username) => $this->apply($username, $vacancy), ['pelamar', 'pelamar2', 'pelamar3', 'pelamar4']);

        $this->interviewed($vacancy, $interview);
        $this->hired($hired);

        $this->demo->now();
        $this->offer($offered);
        $template = $this->assessmentTemplate();
        $recruiter = User::query()->where('username', 'rekrutmen')->sole();
        app(AssignAssessment::class)->handle($this->demo->maker, $new->fresh(), $template, $recruiter, $this->demo->key());
        $this->request(2, 'Tambahan petugas shift malam (demo)');
    }

    private function vacancy(): Vacancy
    {
        $this->demo->at($this->demo->day(-10));
        $request = $this->request(3, 'Kebutuhan operasional (demo)');
        $this->demo->approve($request);
        $vacancy = app(SaveVacancy::class)->handle($this->demo->maker, null, ['title' => 'Petugas Keamanan Gedung (Demo)', 'location' => 'Jakarta Pusat', 'description' => 'Menjaga keamanan area gedung. Data contoh.',
            'requirements' => 'Disiplin dan siap bekerja shift.', 'quantity' => 3, 'opens_on' => $this->demo->day(-10), 'closes_on' => $this->demo->day(30), 'manpower_request_id' => $request->id], $this->demo->key());
        app(SubmitVacancy::class)->handle($this->demo->maker, $vacancy, $this->demo->key());

        return app(DecideVacancy::class)->handle($this->demo->checker, $vacancy->fresh(), 'approve', null, $this->demo->key());
    }

    private function request(int $quantity, string $reason): mixed
    {
        $request = app(SaveManpowerRequest::class)->handle($this->demo->maker, null, ['project_id' => $this->demo->project->id, 'site_id' => $this->demo->site->id, 'position_id' => $this->demo->positions['DEMO-SEC'],
            'quantity' => $quantity, 'target_date' => $this->demo->day(14), 'reason' => $reason], $this->demo->key());
        app(SubmitManpowerRequest::class)->handle($this->demo->maker, $request->fresh(), $this->demo->key());

        return $request->fresh();
    }

    private function apply(string $username, Vacancy $vacancy): Application
    {
        $user = $this->demo->users[$username];
        app(SaveProfile::class)->handle($user, ['name' => $user->name, 'phone' => '0813000000'.$user->id, 'city' => 'Jakarta', 'last_education' => 'SMA', 'consent' => '1'], $this->demo->key());

        return app(SubmitApplication::class)->handle($user->fresh(), $vacancy, ['cv' => $this->demo->pdf('cv '.$username), 'cover_note' => 'Siap bekerja (demo)'], $this->demo->key());
    }

    private function assessmentTemplate(): mixed
    {
        return $this->template ??= app(SaveAssessmentTemplate::class)->handle($this->demo->maker, null, ['code' => 'DEMO-ASM', 'name' => 'Penilaian Wawancara (Demo)', 'criteria' => "Komunikasi | 50 | 5\nKedisiplinan | 50 | 5"], $this->demo->key());
    }

    private mixed $template = null;

    private function interviewed(Vacancy $vacancy, Application $application): void
    {
        $this->demo->at($this->demo->day(-6));
        $stage = app(Candidacies::class)->stages($vacancy)->values()->get(1) ?? app(Candidacies::class)->stages($vacancy)->first();
        app(MoveCandidate::class)->handle($this->demo->maker, $application->fresh(), $stage->id, 'Berkas lengkap (demo)', $this->demo->key());
        $assessment = app(AssignAssessment::class)->handle($this->demo->maker, $application->fresh(), $this->assessmentTemplate(), $this->demo->checker, $this->demo->key());
        $scores = $assessment->template->criteria($assessment->template_version)->get()->mapWithKeys(fn ($c) => [$c->id => 4])->all();
        app(SaveAssessment::class)->handle($this->demo->checker, $assessment->fresh(), $scores, 'Komunikasi baik (demo)', true, $this->demo->key());

        $this->demo->now();
        app(ScheduleInterview::class)->handle($this->demo->maker, $application->fresh(), ['scheduled_at' => $this->demo->day(2).'T10:00', 'place' => 'Kantor Demo', 'interviewer' => 'Tim HR'], $this->demo->key());
    }

    private function offer(Application $application): Offer
    {
        $offer = app(SaveOffer::class)->handle($this->demo->maker, $application->fresh(), ['position_title' => 'Petugas Keamanan', 'start_date' => $this->demo->day(14), 'expires_on' => $this->demo->day(7)], $this->demo->key());
        app(SubmitOffer::class)->handle($this->demo->maker, $offer, $this->demo->key());

        return $offer->fresh();
    }

    private function hired(Application $application): void
    {
        $this->demo->at($this->demo->day(-5));
        $offer = $this->offer($application);
        $this->demo->approve($offer);
        app(RespondOffer::class)->handle($application->user, $offer->fresh(), 'accept', null, $this->demo->key());

        $this->demo->now();
        $employee = app(HireCandidate::class)->handle($this->demo->checker, $application->fresh(), [], $this->demo->key());
        app(UpdateEmployeeProfile::class)->handle($this->demo->maker, $employee, ['nik' => '9999000000000099', 'birth_date' => '1998-03-20'], $this->demo->key());
        app(ValidateEmployee::class)->handle($this->demo->maker, $employee->fresh(), $this->demo->key());

        $contract = app(GenerateContracts::class)->handle($this->demo->maker, ['template_id' => ContractTemplate::query()->where('code', 'DEMO-PKWT')->sole()->id, 'employee_ids' => [$employee->id],
            'start_date' => $this->demo->day(14), 'end_date' => $this->demo->day(379), 'salary' => '4500000'], $this->demo->key());
        app(SubmitContract::class)->handle($this->demo->maker, $contract, $this->demo->key());

        $item = OnboardingCase::query()->where('employee_id', $employee->id)->sole()->items()->orderBy('id')->first();

        if ($item !== null) {
            app(UpdateOnboardingItem::class)->handle($this->demo->maker, $item, ['status' => 'done'], $this->demo->key());
        }
    }
}
