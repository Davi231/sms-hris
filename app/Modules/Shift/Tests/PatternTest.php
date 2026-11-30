<?php

use App\Modules\Shift\Actions\ApplyShiftBulk;
use App\Modules\Shift\Actions\DeactivateCalendarException;
use App\Modules\Shift\Actions\DeactivateShiftPattern;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftPattern;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPattern;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ShiftFixtures as F;

/*
| SHF-005 rotasi dan libur: pola berulang N hari dengan titik awal yang dapat digeser, dan tanggal pengecualian yang menjadi libur.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
    $this->slot = AssignmentFixtures::slot();
    $this->andi = F::placed($this->slot);
    $this->morning = F::template();
    $this->night = F::night();
});

afterEach(fn () => Carbon::setTestNow());

function pattern(array $data = [], $actor = null, ?ShiftPattern $record = null): ?ShiftPattern
{
    return app(SaveShiftPattern::class)->handle($actor ?? F::admin(), $record, $data + ($record ? [] : ['code' => 'ROT'.random_int(100, 99999), 'name' => 'Rotasi', 'site_id' => null,
        'days' => [test()->morning->id, test()->night->id, null]]), 'pt-'.uniqid());
}

function holiday(string $date, array $data = [], $actor = null): ?ShiftCalendarException
{
    return app(SaveCalendarException::class)->handle($actor ?? F::admin(), null, $data + ['site_id' => null, 'date' => $date, 'name' => 'Libur Contoh'], 'ex-'.uniqid());
}

function roll(array $spec): array
{
    return app(ApplyShiftBulk::class)->handle(F::admin(), $spec + ['from' => F::day(), 'to' => F::day(5), 'mode' => 'pattern', 'site_id' => test()->slot['site']->id], 'bk-'.uniqid());
}

/** @return list<string> */
function codes(int $employeeId): array
{
    return ShiftEntry::where('employee_id', $employeeId)->whereIn('state', ['draft', 'published'])->orderBy('work_date')->get()
        ->map(fn (ShiftEntry $e) => $e->kind === 'shift' ? $e->shift_code : $e->kind)->all();
}

it('repeats the cycle, and an offset shifts the starting day', function () {
    $pattern = pattern();
    [$m, $n] = [$this->morning->code, $this->night->code];

    roll(['pattern_id' => $pattern->id]);
    expect(codes($this->andi->employee_id))->toBe([$m, $n, 'off', $m, $n, 'off'])->and(ShiftEntry::pluck('source')->unique()->all())->toBe(['pattern']);

    $budi = F::placed($this->slot);
    roll(['pattern_id' => $pattern->id, 'offset' => 1, 'employee_ids' => [$budi->employee_id]]);
    expect(codes($budi->employee_id))->toBe([$n, 'off', $m, $n, 'off', $m]);
});

it('ranks below bulk and individual entries', function () {
    F::draft($this->andi, 0, $this->night);
    app(ApplyShiftBulk::class)->handle(F::admin(), ['from' => F::day(1), 'to' => F::day(1), 'mode' => 'off', 'site_id' => $this->slot['site']->id], 'b1');

    $result = roll(['pattern_id' => pattern()->id]);
    expect($result['skipped'])->toBe(2)->and(array_slice(codes($this->andi->employee_id), 0, 2))->toBe([$this->night->code, 'off']);
});

it('turns exception dates into days off for their sites, unless switched off', function () {
    $otherSlot = AssignmentFixtures::slot();
    holiday(F::day(1), ['name' => 'Libur Semua']);
    holiday(F::day(2), ['site_id' => $otherSlot['site']->id]);
    $spec = ['from' => F::day(), 'to' => F::day(2), 'mode' => 'shift', 'template_id' => $this->morning->id, 'site_id' => $this->slot['site']->id];

    app(ApplyShiftBulk::class)->handle(F::admin(), $spec, 'b1');
    expect(codes($this->andi->employee_id))->toBe([$this->morning->code, 'off', $this->morning->code])->and(ShiftEntry::where('kind', 'off')->sole()->note)->toBe('Libur Semua');

    app(ApplyShiftBulk::class)->handle(F::admin(), ['holidays' => false] + $spec, 'b2');
    expect(codes($this->andi->employee_id))->toBe(array_fill(0, 3, $this->morning->code));
});

it('validates patterns and keeps them out of the way once inactive', function () {
    $local = F::template(['site_id' => $this->slot['site']->id]);

    expect(fn () => pattern(['days' => []]))->toThrow(ValidationException::class)
        ->and(fn () => pattern(['days' => [999999]]))->toThrow(ValidationException::class)
        ->and(fn () => pattern(['days' => [$local->id]]))->toThrow(ValidationException::class)
        ->and(pattern(['site_id' => $this->slot['site']->id, 'days' => [$local->id, null]])->days()->count())->toBe(2)
        ->and(fn () => pattern([], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(fn () => pattern([], F::admin([['site', $this->slot['site']->id]])))->toThrow(AuthorizationException::class);

    $pattern = pattern();
    $seen = RecordVersion::of($pattern->fresh(), $pattern->days()->get());
    app(SaveShiftPattern::class)->handle(F::admin(), $pattern, ['name' => 'Rotasi Baru', 'days' => [null]], 'u1', $seen);
    expect($pattern->fresh()->days()->count())->toBe(1)
        ->and(fn () => app(SaveShiftPattern::class)->handle(F::admin(), $pattern->fresh(), ['name' => 'Basi'], 'u2', $seen))->toThrow(ValidationException::class);

    app(DeactivateShiftPattern::class)->handle(F::admin(), $pattern, 'Tidak dipakai', 'd1');
    expect(fn () => roll(['pattern_id' => $pattern->id]))->toThrow(ValidationException::class)->and(ShiftPattern::count())->toBe(2);
});

it('keeps one active exception per site and date, within scope', function () {
    $row = holiday(F::day(3));

    expect(fn () => holiday(F::day(3)))->toThrow(ValidationException::class)->and(fn () => holiday('besok'))->toThrow(ValidationException::class)
        ->and(fn () => holiday(F::day(4), ['name' => ' ']))->toThrow(ValidationException::class)
        ->and(holiday(F::day(3), ['site_id' => $this->slot['site']->id])->exists)->toBeTrue()
        ->and(fn () => holiday(F::day(4), [], F::admin([['site', $this->slot['site']->id]])))->toThrow(AuthorizationException::class);

    app(DeactivateCalendarException::class)->handle(F::admin(), $row, 'Batal libur', 'd1');
    expect(holiday(F::day(3))->exists)->toBeTrue()->and(ShiftCalendarException::count())->toBe(3);
});

it('keeps one active holiday per date even when two saves pass the check together', function () {
    $date = F::day(5);
    $actor = F::admin();
    // Meniru simpanan orang lain yang masuk tepat sesudah pemeriksaan "sudah ada?" (di MySQL READ COMMITTED tidak ada kunci celah).
    $raced = false;
    DB::listen(function ($query) use (&$raced, $date) {
        if (! $raced && str_starts_with($query->sql, 'select exists') && str_contains($query->sql, 'shift_calendar_exceptions')) {
            $raced = true;
            ShiftCalendarException::create(['site_id' => null, 'date' => $date, 'name' => 'Libur Lain']);
        }
    });

    expect(fn () => holiday($date, [], $actor))->toThrow(ValidationException::class, __('shf::shf.errors.exception_taken'))->and($raced)->toBeTrue();
});

it('frees the date once a holiday is deactivated', function () {
    $first = holiday(F::day(5));
    app(DeactivateCalendarException::class)->handle(F::admin(), $first, 'Salah tanggal', 'off-1');

    expect(holiday(F::day(5), ['name' => 'Libur Pengganti'])->id)->not->toBe($first->id)->and($first->fresh()->status)->toBe('inactive');
});
