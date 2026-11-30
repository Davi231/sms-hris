<?php

use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\DecideVacancy;
use App\Modules\Recruitment\Actions\SubmitVacancy;
use App\Modules\Recruitment\VacancyBoard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\CareerFixtures as C;

/* ATS-001: lowongan dari permintaan tenaga disetujui, disahkan orang lain, tampil hanya selama terbuka. */

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    C::boot();
});

afterEach(fn () => Carbon::setTestNow());

function atsOpenCount(): int
{
    return app(VacancyBoard::class)->open()->count();
}

it('publishes only after another person approves', function () {
    $staff = C::staff();
    $vacancy = C::draft([], $staff);
    expect(atsOpenCount())->toBe(0);
    app(SubmitVacancy::class)->handle($staff, $vacancy, 's1');
    expect(fn () => app(DecideVacancy::class)->handle($staff, $vacancy->fresh(), 'approve', null, 'd0'))->toThrow(AuthorizationException::class);
    $published = app(DecideVacancy::class)->handle(C::manager(), $vacancy->fresh(), 'approve', null, 'd1');

    expect($published->getAttribute('status'))->toBe('published')->and(atsOpenCount())->toBe(1)
        ->and(app(VacancyBoard::class)->open()->first())->not->toHaveKeys(['project_id', 'site_id']);
});

it('limits the openings to what the manpower request still has', function () {
    expect(fn () => C::draft(['quantity' => 3]))->toThrow(ValidationException::class)
        ->and(fn () => C::draft(['closes_on' => '2026-11-01']))->toThrow(ValidationException::class)
        ->and(C::draft(['quantity' => 2]))->not->toBeNull();
});

it('disappears after the closing date or when closed with a reason', function () {
    $vacancy = C::published();
    Carbon::setTestNow('2026-11-30 16:59:00'); // 23.59 WIB hari terakhir
    expect(atsOpenCount())->toBe(1);
    Carbon::setTestNow('2026-11-30 17:01:00'); // 00.01 WIB besoknya
    expect(atsOpenCount())->toBe(0);

    Carbon::setTestNow('2026-11-02 00:30:00');
    expect(fn () => app(CloseVacancy::class)->handle(C::manager(), $vacancy, '', 'c0'))->toThrow(ValidationException::class);
    app(CloseVacancy::class)->handle(C::manager(), $vacancy, 'Posisi terisi', 'c1');
    expect($vacancy->fresh()->getAttribute('status'))->toBe('closed')->and(atsOpenCount())->toBe(0);
});

it('runs through the management pages', function () {
    $vacancy = C::draft();
    $this->actingAs(C::staff())->get('/recruitment')->assertOk()->assertSee($vacancy->title);
    $this->get('/recruitment/create')->assertOk();
    $this->get("/recruitment/{$vacancy->id}")->assertOk()->assertSee(__('ats::ats.ui.submit'))->assertDontSee(__('ats::ats.ui.approve'));
});
