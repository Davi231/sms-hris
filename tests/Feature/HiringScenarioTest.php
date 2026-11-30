<?php

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Actions\UpdateEmployeeProfile;
use App\Modules\Employee\Actions\ValidateEmployee;
use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Actions\ProgressOnboarding;
use App\Modules\Onboarding\Actions\UpdateOnboardingItem;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Recruitment\Actions\MoveCandidate;
use App\Modules\Recruitment\Candidacies;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\CareerFixtures as C;
use Tests\Support\EmployeeFixtures;
use Tests\Support\HiringFixtures as H;

/*
| E2E-01: permintaan tenaga disetujui -> lowongan -> kandidat direkrut -> kontrak ditandatangani -> onboarding -> penempatan aktif.
| Harus satu ID employee dan kuota terhitung tepat.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('carries one candidate from manpower request to an active placement (E2E-01)', function () {
    $vacancy = C::published(['quantity' => 1]);
    $application = C::apply(C::applicant(), $vacancy);
    $recruiter = H::recruiter();
    $stage = app(Candidacies::class)->stages($vacancy)->first();
    app(MoveCandidate::class)->handle($recruiter, $application, $stage->id, 'Berkas lengkap', 'm1');

    $offer = H::offered($application);
    $this->actingAs($application->user)->get("/career/applications/{$application->id}")->assertOk()->assertSee(__('ats::ats.ui.accept'));
    $this->post("/career/offers/{$offer->id}/respond", ['decision' => 'accept', 'key' => (string) Str::uuid()])->assertSessionHasNoErrors();

    $manager = H::manager();
    $employee = H::hire($application, $manager);
    $again = H::hire($application, $manager); // percobaan ulang: orang yang sama (UAT-ATS)
    expect($again->id)->toBe($employee->id)->and(Employee::where('personal_email', $application->snapshot['email'])->count())->toBe(1)->and($employee->status)->toBe('draft');

    // Kuota lowongan 1: kandidat lain tidak dapat direkrut.
    $second = C::apply(C::applicant(), $vacancy);
    H::accepted($second);
    expect(fn () => H::hire($second))->toThrow(ValidationException::class);

    $case = OnboardingCase::sole();
    $progress = fn (string $step, $actor, array $data = []) => app(ProgressOnboarding::class)->handle($actor, $case->fresh(), $step, $data, 'p-'.uniqid());
    expect($case->employee_id)->toBe($employee->id)->and($case->application_id)->toBe($application->id)
        ->and(fn () => $progress('verify', H::hrManager()))->toThrow(ValidationException::class);

    // Kandidat belum diaktifkan tidak dapat ditempatkan, jadi tidak dapat clock in (UAT-ONB).
    $slot = ['project' => $vacancy->project, 'site' => $vacancy->site, 'position' => $vacancy->position_id];
    expect(fn () => AssignmentFixtures::place($employee, $slot))->toThrow(ValidationException::class);

    $hrData = EmployeeFixtures::hr();
    app(UpdateEmployeeProfile::class)->handle($hrData, $employee, ['nik' => EmployeeFixtures::nik(), 'birth_date' => '1995-04-12'], 'up1');
    app(ValidateEmployee::class)->handle($hrData, $employee->fresh(), 'va1');
    $contract = H::signed(H::approved($employee->fresh()));
    $employee->fresh()->update(['user_id' => User::factory()->create()->id]); // akun karyawan (EMP)

    $item = $case->items()->where('label', 'Dokumen identitas diterima')->sole();
    app(UpdateOnboardingItem::class)->handle(H::hr(), $item, ['status' => 'done'], 'it1');
    $progress('verify', H::hrManager());
    $progress('ready', H::hr());
    $progress('activate', H::hrManager());

    expect($employee->fresh()->status)->toBe('active')->and($contract->number)->not->toBeNull()->and($contract->displayStatus())->toBe('active');

    AssignmentFixtures::place($employee->fresh(), $slot);
    expect(Assignment::where('employee_id', $employee->id)->count())->toBe(1);
});
