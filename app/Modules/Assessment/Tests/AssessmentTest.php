<?php

use App\Modules\Assessment\Actions\AssignAssessment;
use App\Modules\Assessment\Actions\DecideAssessment;
use App\Modules\Assessment\Actions\ReopenAssessment;
use App\Modules\Assessment\Actions\SaveAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentTemplate;
use App\Modules\Recruitment\Candidacies;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\CareerFixtures as C;
use Tests\Support\HiringFixtures as H;

/* ASM: rubrik berbobot, penilai hanya kandidat yang ditugaskan, nilai kosong bukan nol, Final oleh peninjau, skor tidak memutuskan kandidat. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $this->application = C::apply(C::applicant(), C::published());
    $this->recruiter = H::recruiter();
    $this->evaluator = H::evaluator();
    $this->template = app(SaveAssessmentTemplate::class)->handle($this->recruiter, null, ['code' => 'RB1', 'name' => 'Rubrik', 'criteria' => "Komunikasi | 60 | 5\nDisiplin | 40 | 10"], 't1');
});

afterEach(fn () => Carbon::setTestNow());

it('needs weights of exactly 100 percent', function () {
    expect(fn () => app(SaveAssessmentTemplate::class)->handle($this->recruiter, null, ['code' => 'RB2', 'name' => 'x', 'criteria' => 'A | 90 | 5'], 't2'))->toThrow(ValidationException::class);
});

it('scores, finalises by another person, and never decides the candidate', function () {
    $a = app(AssignAssessment::class)->handle($this->recruiter, $this->application, $this->template, $this->evaluator, 'a1');
    [$one, $two] = $this->template->criteria()->get()->all();
    $save = fn (array $scores, bool $send) => app(SaveAssessment::class)->handle($this->evaluator, $a->fresh(), $scores, 'Baik', $send, 's-'.uniqid());

    expect($save([$one->id => '4'], false)->total)->toBeNull()->and(fn () => $save([$one->id => '4'], true))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveAssessment::class)->handle(H::evaluator(), $a, [], null, false, 'x'))->toThrow(NotFoundHttpException::class);
    expect($save([$one->id => '4', $two->id => '8'], true)->total)->toBe(80.0);

    $manager = H::manager();
    app(DecideAssessment::class)->handle($manager, $a->fresh(), 'approve', 'recommend', 'Layak', 'd1');
    expect($a->fresh()->getAttribute('status'))->toBe('final')->and(app(Candidacies::class)->find($this->application))->toBeNull()
        ->and(fn () => $save([$one->id => '1', $two->id => '1'], false))->toThrow(ValidationException::class);

    app(ReopenAssessment::class)->handle($manager, $a->fresh(), 'Ada koreksi', 'r1');
    expect($a->fresh()->getAttribute('status'))->toBe('returned');
    $this->actingAs($this->evaluator)->get("/assessments/{$a->id}")->assertOk();
    $this->actingAs($manager)->get("/assessments/compare/{$this->application->vacancy_id}")->assertOk();
    $this->actingAs($this->recruiter)->get('/assessments/templates')->assertOk();
});
