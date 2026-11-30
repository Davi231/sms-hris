<?php

use App\Modules\Career\Actions\WithdrawApplication;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Actions\CloseVacancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CareerFixtures as C;

/* CAR-001..004: publik hanya lowongan terbuka; profil + persetujuan; lamaran dengan nomor referensi; tutup/duplikat ditolak; tarik. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    C::boot();
    $this->vacancy = C::published();
});

afterEach(fn () => Carbon::setTestNow());

it('lists and filters only open vacancies for guests', function () {
    $draft = C::draft(['title' => 'Belum Terbit']);

    $this->get('/careers')->assertOk()->assertSee($this->vacancy->title)->assertDontSee('Belum Terbit')->assertDontSee($this->vacancy->project->name);
    $this->get('/careers?q=Kebersihan&location='.urlencode('Jakarta Selatan'))->assertOk()->assertSee($this->vacancy->title);
    $this->get('/careers?q=tidakada')->assertOk()->assertSee(__('common.ui.empty_no_results_title'));
    $this->get("/careers/{$this->vacancy->id}")->assertOk()->assertSee('Teliti dan disiplin.');
    $this->get("/careers/{$draft->id}")->assertNotFound();
    $this->get("/careers/{$this->vacancy->id}/apply")->assertRedirect('/login');
});

it('needs a profile with consent, then accepts a CV and gives a unique reference', function () {
    $user = C::applicant(false);
    expect(fn () => C::apply($user, $this->vacancy))->toThrow(ValidationException::class);

    $profile = ['name' => 'Sari', 'phone' => '081211112222', 'city' => 'Bogor', 'last_education' => 'SMK', 'key' => (string) Str::uuid()];
    $this->actingAs($user)->post('/career/profile', $profile)->assertSessionHasErrors('consent');
    $this->post('/career/profile', ['consent' => '1', 'key' => (string) Str::uuid()] + $profile)->assertSessionHasNoErrors();
    $this->get("/careers/{$this->vacancy->id}/apply")->assertOk()->assertSee(__('car::car.ui.send'));
    $this->post("/careers/{$this->vacancy->id}/apply", ['cv' => C::cv(), 'key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $application = Application::sole();

    Storage::disk('career')->assertExists($application->cv_path);
    expect($application->reference)->toStartWith('APP-2611-')->and($application->snapshot['name'])->toBe('Sari');
    $this->get('/career/applications')->assertOk()->assertSee($application->reference)->assertSee(__('car::car.status.submitted'));
    $this->get("/career/applications/{$application->id}")->assertOk()->assertSee('cv.pdf');
});

it('refuses a bad file, a duplicate, and a closed vacancy', function () {
    $user = C::applicant();
    $bad = UploadedFile::fake()->createWithContent('cv.pdf', 'bukan pdf');
    expect(fn () => C::apply($user, $this->vacancy, $bad))->toThrow(ValidationException::class)->and(Storage::disk('career')->allFiles())->toBe([]);
    C::apply($user, $this->vacancy);
    expect(fn () => C::apply($user, $this->vacancy))->toThrow(ValidationException::class)->and(Application::count())->toBe(1);

    app(CloseVacancy::class)->handle(C::manager(), $this->vacancy->fresh(), 'Terisi', 'c1');
    $late = C::applicant();
    expect(fn () => C::apply($late, $this->vacancy->fresh()))->toThrow(ValidationException::class);
    $this->actingAs($late)->get("/careers/{$this->vacancy->id}/apply")->assertOk()->assertSee(__('car::car.errors.closed'));
});

it('lets the applicant withdraw and apply again while the vacancy is open', function () {
    $user = C::applicant();
    $first = C::apply($user, $this->vacancy);
    app(WithdrawApplication::class)->handle($user, $first, 'Berubah rencana', 'w1');
    $second = C::apply($user, $this->vacancy);

    expect($first->fresh()->getAttribute('status'))->toBe('withdrawn')->and($second->reference)->not->toBe($first->reference)
        ->and(fn () => app(WithdrawApplication::class)->handle($user, $first->fresh(), null, 'w2'))->toThrow(ValidationException::class);
});

it('shows incoming applications to recruitment on the vacancy page', function () {
    $application = C::apply(C::applicant(), $this->vacancy);

    $this->actingAs(C::manager())->get("/recruitment/{$this->vacancy->id}")->assertOk()->assertSee($application->reference);
});
