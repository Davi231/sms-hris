<?php

use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Recruitment\Actions\MoveCandidate;
use App\Modules\Recruitment\Actions\RejectCandidate;
use App\Modules\Recruitment\Actions\ReopenCandidate;
use App\Modules\Recruitment\Actions\RespondOffer;
use App\Modules\Recruitment\Actions\SaveStages;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Candidacies;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\CareerFixtures as C;
use Tests\Support\HiringFixtures as H;
use Tests\Support\OrgFixtures as O;

/* ATS-002..005: tahap terkonfigurasi dan tercatat, keputusan beralasan, wawancara, penawaran, perekrutan sekali. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    $this->vacancy = C::published();
    $this->application = C::apply(C::applicant(), $this->vacancy);
    $this->recruiter = H::recruiter();
});

afterEach(fn () => Carbon::setTestNow());

it('moves through configurable stages with reasons, and can reject then reopen', function () {
    app(SaveStages::class)->handle($this->recruiter, $this->vacancy->project->service_type_id, "Berkas\nTes lapangan", 'st1');
    $stages = app(Candidacies::class)->stages($this->vacancy->fresh());
    expect($stages->pluck('name')->all())->toBe(['Berkas', 'Tes lapangan'])
        ->and(fn () => app(MoveCandidate::class)->handle($this->recruiter, $this->application, $stages[0]->id, '', 'm0'))->toThrow(ValidationException::class);

    app(MoveCandidate::class)->handle($this->recruiter, $this->application, $stages[1]->id, 'Lolos berkas', 'm1');
    app(ScheduleInterview::class)->handle($this->recruiter, $this->application, ['scheduled_at' => '2026-11-05T09:00', 'place' => 'Kantor pusat'], 'i1');
    app(RejectCandidate::class)->handle($this->recruiter, $this->application, 'Tidak sesuai', 'r1');
    expect(fn () => app(MoveCandidate::class)->handle($this->recruiter, $this->application, $stages[0]->id, 'x', 'm2'))->toThrow(ValidationException::class);
    app(ReopenCandidate::class)->handle($this->recruiter, $this->application, 'Dibutuhkan lagi', 'o1');
    $candidacy = app(Candidacies::class)->find($this->application);

    expect($candidacy->outcome)->toBeNull()->and($candidacy->events()->count())->toBe(4)->and($this->application->fresh()->getAttribute('status'))->toBe('in_process')
        ->and($candidacy->interviews()->first()->scheduled_at->format('H:i'))->toBe('02:00'); // 09.00 WIB
});

it('hires only on an accepted offer, once, and opens onboarding', function () {
    expect(fn () => H::hire($this->application))->toThrow(ValidationException::class);
    $offer = H::offered($this->application);
    Carbon::setTestNow('2026-11-11 00:30:00'); // lewat batas jawaban
    expect(fn () => app(RespondOffer::class)->handle($this->application->user, $offer, 'accept', null, 'x1'))->toThrow(ValidationException::class);
    Carbon::setTestNow('2026-11-02 00:30:00');
    app(RespondOffer::class)->handle($this->application->user, $offer->fresh(), 'accept', null, 'x2');
    $first = H::hire($this->application);
    $second = H::hire($this->application);

    expect($second->id)->toBe($first->id)->and(OnboardingCase::count())->toBe(1)->and(Employee::count())->toBe(Employee::count())
        ->and($this->application->fresh()->getAttribute('status'))->toBe('completed');
});

it('shows candidate pages only to recruitment with access', function () {
    $url = "/recruitment/candidates/{$this->application->id}";

    $this->actingAs($this->recruiter)->get("/recruitment/{$this->vacancy->id}/candidates")->assertOk()->assertSee($this->application->reference);
    $this->get($url)->assertOk()->assertSee($this->application->snapshot['phone']);
    $this->get("{$url}/cv")->assertOk();
    $this->get('/recruitment/stages')->assertOk();
    $this->actingAs(O::user(['ATS.view'], [['resource', 'vacancy', 999999]]))->get($url)->assertNotFound();
    $this->actingAs(O::user(['ATS.view']))->get("{$url}/cv")->assertForbidden();
    $this->actingAs($this->application->user)->get($url)->assertForbidden();
});
