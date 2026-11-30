<?php

use App\Modules\Shift\Actions\DeactivateShiftTemplate;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ShiftFixtures as F;

/*
| SHF-001 master shift: jam mulai/akhir, istirahat, lintas tanggal. Perubahan jam = versi baru bertanggal efektif (BR-02). Tidak ada hard delete.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

it('creates a template with its first version, deriving shifts that cross midnight', function () {
    $day = F::template(['code' => 'PAGI']);
    $night = F::night(['code' => 'MALAM']);
    $early = $day->versionOn(F::day());
    $late = $night->versionOn(F::day());

    expect($day->status)->toBe('active')->and($early->version)->toBe(1)->and($early->crossesMidnight())->toBeFalse()->and($early->durationMinutes())->toBe(480)
        ->and($late->crossesMidnight())->toBeTrue()->and($late->durationMinutes())->toBe(480)->and(AuditLog::where('action', 'shift.template.saved')->count())->toBe(2);
});

it('validates times, the break window, and the code', function () {
    F::template(['code' => 'PAGI']);
    $save = fn (array $data) => fn () => F::template($data);

    foreach ([
        ['start_time' => '8 pagi'], ['end_time' => '24:00'], ['start_time' => '08:00', 'end_time' => '08:00'],
        ['break_minutes' => 480], ['break_minutes' => -1], ['break_start' => '07:00'], ['break_start' => '15:30', 'break_minutes' => 60],
        ['break_start' => '12:00', 'break_minutes' => 0], ['code' => 'pagi'], ['code' => 'a b'], ['name' => ' '], ['effective_from' => '2026-13-01'], ['site_id' => 999999],
    ] as $bad) {
        expect($save($bad))->toThrow(ValidationException::class);
    }

    $night = F::night(['break_start' => '23:30', 'break_minutes' => 30]);
    $none = F::template(['break_start' => null, 'break_minutes' => 45]);
    expect($night->versionOn(F::day())->break_start)->toBe('23:30')->and($none->versionOn(F::day())->break_minutes)->toBe(45)->and(ShiftTemplate::count())->toBe(3);
});

it('adds a dated version when times change, so earlier dates keep the old hours', function () {
    $actor = F::admin();
    $template = F::template([], $actor);
    $save = fn (array $data, ?string $version = null) => app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), $data, 'u-'.uniqid(), $version);

    $renamed = $save(['name' => 'Pagi Baru']);
    expect($renamed->name)->toBe('Pagi Baru')->and($renamed->versions()->count())->toBe(1);

    expect(fn () => $save(['start_time' => '07:00', 'effective_from' => F::day(-1), 'reason' => 'Ubah']))->toThrow(ValidationException::class)
        ->and(fn () => $save(['start_time' => '07:00', 'effective_from' => F::day(5), 'reason' => ' ']))->toThrow(ValidationException::class);

    $save(['start_time' => '07:00', 'effective_from' => F::day(5), 'reason' => 'Jam baru']);
    $template = $template->fresh();
    expect($template->versionOn(F::day(4))->start_time)->toBe('08:00')->and($template->versionOn(F::day(5))->start_time)->toBe('07:00')
        ->and($template->versionOn(F::day(5))->end_time)->toBe('16:00')->and($template->versionOn(F::day(-40)))->toBeNull()
        ->and(fn () => $save(['code' => 'LAIN']))->toThrow(ValidationException::class);
});

it('does not add a version when only the name changes while later hours are already scheduled', function () {
    $actor = F::admin();
    $template = F::template([], $actor);
    app(SaveShiftTemplate::class)->handle($actor, $template, ['start_time' => '07:00', 'effective_from' => F::day(10), 'reason' => 'Jadwal baru'], 'v2');

    // Formulir ubah membawa jam yang berlaku hari ini.
    app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), ['name' => 'Nama Baru', 'start_time' => '08:00', 'end_time' => '16:00', 'break_start' => '12:00', 'break_minutes' => 60, 'effective_from' => F::day()], 'n1');
    $template = $template->fresh();

    expect($template->name)->toBe('Nama Baru')->and($template->versions()->count())->toBe(2)
        ->and($template->versionOn(F::day())->start_time)->toBe('08:00')->and($template->versionOn(F::day(10))->start_time)->toBe('07:00');
});

it('refuses a stale form and a repeated key', function () {
    $actor = F::admin();
    $template = F::template([], $actor);
    $seen = RecordVersion::of($template->fresh(), $template->versions()->get());
    app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), ['name' => 'Duluan'], 'k1', $seen);

    expect(fn () => app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), ['name' => 'Belakangan'], 'k2', $seen))->toThrow(ValidationException::class)
        ->and(app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), ['name' => 'Lagi'], 'k1'))->toBeNull()
        ->and($template->fresh()->name)->toBe('Duluan');
});

it('is deactivated with a reason instead of deleted, then frozen', function () {
    $actor = F::admin();
    $template = F::template([], $actor);
    $off = fn (string $reason, string $key) => app(DeactivateShiftTemplate::class)->handle($actor, $template->fresh(), $reason, $key);

    expect(fn () => $off(' ', 'd0'))->toThrow(ValidationException::class);
    expect($off('Tidak dipakai', 'd1')->status)->toBe('inactive')->and(ShiftTemplate::count())->toBe(1)
        ->and(fn () => $off('x', 'd2'))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveShiftTemplate::class)->handle($actor, $template->fresh(), ['name' => 'X'], 'u1'))->toThrow(ValidationException::class);
});

it('keeps company templates to company scope and site templates to that site', function () {
    $slot = AssignmentFixtures::slot();
    $other = AssignmentFixtures::slot();
    $local = F::admin([['site', $slot['site']->id]]);

    expect(F::template(['site_id' => $slot['site']->id], $local)->site_id)->toBe($slot['site']->id)
        ->and(fn () => F::template([], $local))->toThrow(AuthorizationException::class)
        ->and(fn () => F::template(['site_id' => $other['site']->id], $local))->toThrow(AuthorizationException::class)
        ->and(fn () => F::template([], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(fn () => F::template([], F::editor()))->toThrow(AuthorizationException::class)
        ->and(F::template([], F::manager())->exists)->toBeTrue();
});
