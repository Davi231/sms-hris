<?php

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Modules\Contract\Models\Contract;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\CareerFixtures as C;
use Tests\Support\EmployeeFixtures;
use Tests\Support\Forms as F;
use Tests\Support\HiringFixtures as H;

/* Setiap formulir Fase 4 ditekan dari halaman yang tampil (nama isian, kunci, tombol), lalu hasilnya diperiksa. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('submits every recruitment and assessment form', function () {
    $vacancy = C::published(['quantity' => 2]);
    $application = C::apply(C::applicant(), $vacancy);
    $recruiter = H::recruiter()->fresh();
    $manager = H::manager()->fresh();
    $evaluator = H::evaluator()->fresh();
    $page = "/recruitment/candidates/{$application->id}";
    $base = "/recruitment/candidates/{$application->id}";

    $this->actingAs($recruiter);
    F::ok($this, '/recruitment/stages', '/recruitment/stages', ['stages' => "Seleksi berkas\nWawancara\nPenawaran"]);
    F::ok($this, $page, "{$base}/move", ['reason' => 'Berkas lengkap']);
    F::ok($this, $page, "{$base}/interviews", ['scheduled_at' => '2026-11-05T10:00', 'place' => 'Kantor pusat', 'interviewer' => 'Tim HR']);
    $interview = Interview::query()->latest('id')->firstOrFail();
    F::ok($this, $page, "/recruitment/interviews/{$interview->id}", ['result' => 'Baik', 'status' => 'done']);
    expect($interview->fresh()->status)->toBe('done');

    // Asesmen: template, penugasan, nilai, keputusan, buka kembali, nonaktifkan.
    F::ok($this, '/assessments/templates', '/assessments/templates', ['code' => 'UJI-ASM', 'name' => 'Wawancara', 'criteria' => "Komunikasi | 50 | 5\nTeknis | 50 | 5"]);
    $template = AssessmentTemplate::query()->where('code', 'UJI-ASM')->sole();
    F::ok($this, '/assessments/templates', "/assessments/templates/{$template->id}", ['name' => 'Wawancara dasar']);
    expect($template->fresh()->name)->toBe('Wawancara dasar');
    F::ok($this, $page, "/assessments/candidates/{$application->id}", ['template_id' => (string) $template->id, 'evaluator' => $evaluator->email]);
    $assessment = Assessment::query()->sole();
    $this->actingAs($evaluator);
    preg_match_all('/name="scores\[(\d+)\]"/', $this->get("/assessments/{$assessment->id}")->getContent(), $found); // kriteria seperti yang tampil
    $scores = array_fill_keys($found[1], '4');
    expect($scores)->toHaveCount(2);
    F::ok($this, "/assessments/{$assessment->id}", "/assessments/{$assessment->id}", ['scores' => $scores, 'summary' => 'Layak', 'intent' => 'send']);
    $this->actingAs($manager);
    F::ok($this, "/assessments/{$assessment->id}", "/assessments/{$assessment->id}/decide", ['decision' => 'approve', 'recommendation' => 'recommend', 'note' => 'Setuju']);
    F::ok($this, "/assessments/{$assessment->id}", "/assessments/{$assessment->id}/reopen", ['reason' => 'Perlu dinilai ulang']);
    $this->actingAs($recruiter);
    F::ok($this, '/assessments/templates', "/assessments/templates/{$template->id}/retire");
    expect($template->fresh()->status)->not->toBe('active');

    // Penawaran sampai diterima, lalu rekrut.
    F::ok($this, $page, "{$base}/offers", ['position_title' => 'Petugas', 'start_date' => '2026-11-02', 'expires_on' => '2026-11-10', 'note' => 'Penawaran awal']);
    $offer = Offer::query()->sole();
    F::ok($this, $page, "/recruitment/offers/{$offer->id}/submit");
    $this->actingAs($manager);
    F::ok($this, $page, "/recruitment/offers/{$offer->id}/decide", ['decision' => 'approve']);
    $this->actingAs($recruiter);
    F::ok($this, $page, "/recruitment/offers/{$offer->id}/response", ['decision' => 'accept', 'note' => 'Diterima lewat telepon']);
    $this->actingAs($manager);
    F::ok($this, $page, "{$base}/hire", ['join_date' => '2026-11-02']);
    expect(OnboardingCase::query()->count())->toBe(1);

    // Tolak lalu buka lagi pelamar kedua.
    $second = C::apply(C::applicant(), $vacancy);
    $this->actingAs($recruiter);
    F::ok($this, "/recruitment/candidates/{$second->id}", "/recruitment/candidates/{$second->id}/reject", ['reason' => 'Belum sesuai kebutuhan']);
    F::ok($this, "/recruitment/candidates/{$second->id}", "/recruitment/candidates/{$second->id}/reopen", ['reason' => 'Dipertimbangkan lagi']);
});

it('submits every contract and onboarding form', function () {
    $employee = AssignmentFixtures::employee();
    $hr = H::hr()->fresh();
    $boss = H::hrManager()->fresh();

    $this->actingAs($hr);
    F::ok($this, '/contracts/templates', '/contracts/templates', ['code' => 'PKWTUJI', 'name' => 'PKWT uji', 'type' => 'pkwt', 'body' => "Nomor: {{contract.number}}\nNama: {{employee.name}}"]);
    $template = ContractTemplate::query()->where('code', 'PKWTUJI')->sole();
    F::ok($this, '/contracts/templates', "/contracts/templates/{$template->id}", ['body' => "PERJANJIAN\nNomor: {{contract.number}}\nNama: {{employee.name}}\nMulai: {{contract.start_date}}"]);
    $version = $template->versions()->latest('id')->first();
    F::ok($this, '/contracts/templates', "/contracts/versions/{$version->id}/submit");
    $this->actingAs($boss);
    F::ok($this, '/contracts/templates', "/contracts/versions/{$version->id}/decide", ['decision' => 'approve']);

    $generate = function () use ($employee, $hr, $template) {
        $this->actingAs($hr);
        F::ok($this, '/contracts/generate', '/contracts/generate', ['template_id' => (string) $template->id, 'employee_ids' => [(string) $employee->id], 'start_date' => '2026-11-02', 'end_date' => '2026-11-30']);

        return Contract::query()->latest('id')->firstOrFail();
    };
    $first = $generate();
    F::ok($this, "/contracts/{$first->id}", "/contracts/{$first->id}/submit");
    $this->actingAs($boss);
    F::ok($this, "/contracts/{$first->id}", "/contracts/{$first->id}/decide", ['decision' => 'approve']);
    $this->actingAs($hr);
    F::ok($this, "/contracts/{$first->id}", "/contracts/{$first->id}/send");
    F::ok($this, "/contracts/{$first->id}", "/contracts/{$first->id}/sign", ['signed_on' => '2026-11-02', 'evidence' => A::selfie()]);
    $this->actingAs($hr);
    $this->get("/contracts/{$first->id}/evidence")->assertOk();
    $this->actingAs($boss); // mengakhiri kontrak memakai izin persetujuan
    F::ok($this, "/contracts/{$first->id}", "/contracts/{$first->id}/terminate", ['terminated_on' => '2026-11-02', 'reason' => 'Contoh pengakhiran']);
    $second = $generate();
    F::ok($this, "/contracts/{$second->id}", "/contracts/{$second->id}/cancel", ['reason' => 'Salah buat']);
    expect([$first->fresh()->getAttribute('status'), $second->fresh()->getAttribute('status')])->toBe(['terminated', 'cancelled']);

    // Onboarding
    $new = EmployeeFixtures::draft();
    F::ok($this, '/onboarding', '/onboarding', ['employee_number' => $new->employee_number, 'start_date' => '2026-11-02']);
    $case = OnboardingCase::query()->where('employee_id', $new->id)->sole();
    F::ok($this, '/onboarding/requirements', '/onboarding/requirements', ['requirements' => 'Serah terima seragam | manual | ya']);
    $item = $case->items()->where('kind', 'manual')->firstOrFail();
    F::ok($this, "/onboarding/{$case->id}", "/onboarding/items/{$item->id}", ['status' => 'done', 'note' => 'Lengkap', 'due_date' => '2026-11-03']);
    expect($item->fresh()->status)->toBe('done');
    F::ok($this, "/onboarding/{$case->id}", "/onboarding/{$case->id}/pic", ['pic' => $hr->email]);
    F::ok($this, "/onboarding/{$case->id}", "/onboarding/{$case->id}/cancel", ['reason' => 'Batal bergabung']);
    expect($case->fresh()->getAttribute('status'))->toBe('cancelled');
});
