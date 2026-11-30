<?php

use App\Modules\Onboarding\Actions\CreateOnboarding;
use App\Modules\Onboarding\Actions\ProgressOnboarding;
use App\Modules\Onboarding\Actions\SaveRequirements;
use App\Modules\Onboarding\Actions\UpdateOnboardingItem;
use App\Modules\Onboarding\Models\OnboardingCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFixtures;
use Tests\Support\HiringFixtures as H;

/* ONB: checklist menahan aktivasi kecuali dikecualikan resmi; aktivasi sesuai tanggal; satu proses per karyawan. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    H::boot();
    app(SaveRequirements::class)->handle(H::hr(), null, "Dokumen | manual | ya\nData divalidasi | employee_validated | ya\nSeragam | manual | tidak", 'r1');
    $this->employee = EmployeeFixtures::draft();
    $this->case = app(CreateOnboarding::class)->handle(H::hr(), $this->employee->employee_number, '2026-11-05', 'c1');
});

afterEach(fn () => Carbon::setTestNow());

it('keeps one case per employee and holds activation until prerequisites and date', function () {
    app(CreateOnboarding::class)->handle(H::hr(), $this->employee->employee_number, '2026-11-05', 'c2');
    $run = fn (string $step, $actor, array $data = []) => app(ProgressOnboarding::class)->handle($actor, $this->case->fresh(), $step, $data, 'p-'.uniqid());
    [$doc, $valid] = $this->case->items()->orderBy('id')->get()->take(2)->all();

    expect(OnboardingCase::count())->toBe(1)->and(fn () => $run('verify', H::hrManager()))->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateOnboardingItem::class)->handle(H::hr(), $valid, ['status' => 'done'], 'i0'))->toThrow(ValidationException::class)
        ->and(fn () => app(UpdateOnboardingItem::class)->handle(H::hr(), $valid, ['status' => 'waived', 'note' => 'x'], 'i1'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UpdateOnboardingItem::class)->handle(H::hrManager(), $valid, ['status' => 'waived'], 'i2'))->toThrow(ValidationException::class);

    app(UpdateOnboardingItem::class)->handle(H::hr(), $doc, ['status' => 'done'], 'i3');
    app(UpdateOnboardingItem::class)->handle(H::hrManager(), $valid, ['status' => 'waived', 'note' => 'Disetujui direksi'], 'i4');
    $run('verify', H::hrManager());
    $run('ready', H::hr());
    expect(fn () => $run('activate', H::hrManager()))->toThrow(ValidationException::class); // belum tanggal mulai
    Carbon::setTestNow('2026-11-05 00:30:00');
    expect(fn () => $run('activate', H::hrManager()))->toThrow(ValidationException::class)->and($this->employee->fresh()->status)->toBe('draft'); // data belum divalidasi
});

it('renders the management pages', function () {
    $this->actingAs(H::hr())->get('/onboarding')->assertOk()->assertSee($this->employee->full_name);
    $this->get("/onboarding/{$this->case->id}")->assertOk()->assertSee('Dokumen');
    $this->get('/onboarding/requirements')->assertOk();
});
