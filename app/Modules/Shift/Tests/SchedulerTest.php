<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Shift\Actions\DeactivateShiftTemplate;
use App\Modules\Shift\Actions\DiscardShiftDraft;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Models\ShiftEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ShiftFixtures as F;

/*
| SHF-002 jadwal individu: draf per karyawan per tanggal kerja; butuh penempatan yang mencakup tanggal dan site yang menerima jadwal; shift
| tumpang tindih ditolak, termasuk shift lintas hari. Dua orang pada tim yang sama dapat berbeda jadwal.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

function errorsOf(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('stores absolute times in the site zone; a night shift belongs to the day it starts', function () {
    $slot = AssignmentFixtures::slot([], ['timezone' => 'Asia/Makassar']);
    $placement = F::placed($slot);
    $row = F::draft($placement, 1, F::night());

    expect($row->state)->toBe('draft')->and($row->source)->toBe('individual')->and($row->revision)->toBe(1)->and($row->work_date->toDateString())->toBe(F::day(1))
        ->and($row->timezone)->toBe('Asia/Makassar')->and($row->starts_at->toDateTimeString())->toBe('2026-11-03 14:00:00')
        ->and($row->ends_at->toDateTimeString())->toBe('2026-11-03 22:00:00')->and($row->break_starts_at->toDateTimeString())->toBe('2026-11-03 18:00:00')
        ->and($row->crossesMidnight())->toBeTrue()->and($row->site_id)->toBe($slot['site']->id)->and($row->project_id)->toBe($slot['project']->id);
});

it('lets two people on the same team have different shifts, and keeps one draft per day', function () {
    $slot = AssignmentFixtures::slot();
    $andi = F::placed($slot);
    $budi = F::placed($slot);
    [$morning, $night] = [F::template(), F::night()];

    $first = F::draft($andi, 1, $morning);
    F::draft($budi, 1, $night);
    $again = F::draft($andi, 1, $night);

    expect($again->id)->toBe($first->id)->and($again->template_version_id)->toBe($night->versionOn(F::day(1))->id)->and(ShiftEntry::count())->toBe(2)
        ->and(ShiftEntry::where('employee_id', $budi->employee_id)->sole()->shift_code)->toBe($night->code);
});

it('records a day off without times', function () {
    $row = F::draft(F::placed(), 2, null, ['kind' => 'off', 'note' => 'Libur mingguan']);

    expect($row->kind)->toBe('off')->and($row->starts_at)->toBeNull()->and($row->note)->toBe('Libur mingguan');
});

it('uses the template version in force on the work date', function () {
    $placement = F::placed();
    $template = F::template();
    app(SaveShiftTemplate::class)->handle(F::admin(), $template, ['start_time' => '07:00', 'effective_from' => F::day(5), 'reason' => 'Baru'], 'v2');

    expect(F::draft($placement, 4, $template)->starts_at->format('H:i'))->toBe('01:00')->and(F::draft($placement, 5, $template)->starts_at->format('H:i'))->toBe('00:00');
});

it('refuses a date without a placement, an unusable site, or an unusable template', function () {
    $slot = AssignmentFixtures::slot();
    $placement = F::placed($slot, null, ['end_date' => F::day(10)]);
    $elsewhere = F::template(['site_id' => AssignmentFixtures::slot()['site']->id]);
    $off = F::template();
    app(DeactivateShiftTemplate::class)->handle(F::admin(), $off, 'Tutup', 'd1');
    $future = F::template(['effective_from' => F::day(8)]);

    expect(errorsOf(fn () => F::draft($placement, 11)))->toHaveKey('assignment_id')
        ->and(errorsOf(fn () => F::draft($placement, -1)))->toHaveKey('assignment_id')
        ->and(errorsOf(fn () => F::draft($placement, 1, $elsewhere)))->toHaveKey('template_id')
        ->and(errorsOf(fn () => F::draft($placement, 1, $off)))->toHaveKey('template_id')
        ->and(errorsOf(fn () => F::draft($placement, 7, $future)))->toHaveKey('template_id')
        ->and(errorsOf(fn () => F::draft($placement, 1, null, ['kind' => 'shift', 'template_id' => null])))->toHaveKey('template_id')
        ->and(errorsOf(fn () => F::draft($placement, 1, null, ['kind' => 'lembur'])))->toHaveKey('kind')
        ->and(errorsOf(fn () => F::draft($placement, 1, null, ['kind' => 'none'])))->toHaveKey('kind');

    $slot['site']->update(['status' => 'inactive']);
    expect(errorsOf(fn () => F::draft($placement, 1)))->toHaveKey('site_id')->and(ShiftEntry::count())->toBe(0);
});

it('resolves the placement by itself when there is exactly one', function () {
    $placement = F::placed();

    expect(F::draft($placement, 1, null, ['assignment_id' => null])->assignment_id)->toBe($placement->id);
});

it('rejects overlapping shifts, also across midnight and against published ones', function () {
    $placement = F::placed();
    $night = F::night();
    $dawn = F::template(['start_time' => '05:00', 'end_time' => '13:00', 'break_start' => null, 'break_minutes' => 0]);
    $six = F::template(['start_time' => '06:00', 'end_time' => '14:00', 'break_start' => null, 'break_minutes' => 0]);

    F::draft($placement, 1, $night);
    expect(errorsOf(fn () => F::draft($placement, 2, $dawn)))->toHaveKey('template_id')
        ->and(F::draft($placement, 2, $six)->state)->toBe('draft')
        ->and(errorsOf(fn () => F::draft($placement, 0, F::template(['start_time' => '20:00', 'end_time' => '23:00', 'break_start' => null, 'break_minutes' => 0]))))->toBe([]);

    F::publish();
    expect(errorsOf(fn () => F::draft($placement, 2, $dawn)))->toHaveKey('template_id');
});

it('applies a minimum rest between shifts only when one is configured', function () {
    $placement = F::placed();
    $late = F::template(['start_time' => '15:00', 'end_time' => '23:00', 'break_start' => null, 'break_minutes' => 0]);
    $early = F::template(['start_time' => '05:00', 'end_time' => '13:00', 'break_start' => null, 'break_minutes' => 0]);
    F::draft($placement, 1, $late);
    expect(errorsOf(fn () => F::draft($placement, 2, $early)))->toBe([]);

    SystemParameter::create(['key' => 'shf.min_rest_minutes', 'version' => 1, 'value' => 480, 'status' => 'approved', 'effective_from' => '2026-01-01']);
    expect(errorsOf(fn () => F::draft($placement, 2, $early)))->toHaveKey('template_id');
});

it('discards a draft but keeps the record', function () {
    $actor = F::admin();
    $row = F::draft(F::placed(), 1);
    $gone = app(DiscardShiftDraft::class)->handle($actor, $row, 'x1');

    expect($gone->state)->toBe('discarded')->and(ShiftEntry::count())->toBe(1)->and(fn () => app(DiscardShiftDraft::class)->handle($actor, $gone, 'x2'))->toThrow(ValidationException::class)
        ->and(F::draft($row->assignment, 1)->revision)->toBe(2);
});

it('allows editing only with a write permission inside the scope', function () {
    $slot = AssignmentFixtures::slot();
    $placement = F::placed($slot);
    $template = F::template();

    expect(F::draft($placement, 1, $template, [], F::editor([['site', $slot['site']->id]]))->state)->toBe('draft')
        ->and(F::draft($placement, 2, $template, [], F::manager([['project', $slot['project']->id]]))->state)->toBe('draft')
        ->and(fn () => F::draft($placement, 3, $template, [], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(fn () => F::draft($placement, 3, $template, [], F::editor([['site', $slot['site']->id + 99]])))->toThrow(AuthorizationException::class)
        ->and(ShiftEntry::count())->toBe(2);
});
