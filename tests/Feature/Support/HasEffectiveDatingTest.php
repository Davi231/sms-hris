<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Models\EffectiveRecord;

/*
| HasEffectiveDating (PRD aturan 3): versi berlaku saat kejadian. Tanggal mulai dan
| akhir inklusif; akhir null = masih berlaku. Tanggal yang dipakai adalah tanggal
| lokal site (aturan waktu), diberikan oleh pemanggil.
*/

beforeEach(function () {
    Schema::create('guard_effective_records', function ($table) {
        $table->id();
        $table->string('code');
        $table->date('effective_from');
        $table->date('effective_to')->nullable();
    });

    EffectiveRecord::create(['code' => 'v1', 'effective_from' => '2026-01-01', 'effective_to' => '2026-06-30']);
    EffectiveRecord::create(['code' => 'v2', 'effective_from' => '2026-07-01', 'effective_to' => null]);
});

it('picks the version in force on the event date', function (string $date, ?string $code) {
    expect(EffectiveRecord::effectiveOn($date)->value('code'))->toBe($code);
})->with([
    'before first version' => ['2025-12-31', null],
    'first day of v1' => ['2026-01-01', 'v1'],
    'last day of v1 (inclusive)' => ['2026-06-30', 'v1'],
    'first day of v2' => ['2026-07-01', 'v2'],
    'open-ended v2 later' => ['2030-01-01', 'v2'],
]);

it('accepts Carbon dates and ignores the time of day', function () {
    expect(EffectiveRecord::effectiveOn(Carbon::parse('2026-06-30 23:59:59'))->value('code'))->toBe('v1');
});

it('uses today for effectiveNow', function () {
    Carbon::setTestNow('2026-08-15');

    expect(EffectiveRecord::effectiveNow()->value('code'))->toBe('v2');

    Carbon::setTestNow();
});

it('tells whether a single record was in force on a date', function () {
    $v1 = EffectiveRecord::where('code', 'v1')->sole();

    expect($v1->isEffectiveOn('2026-03-01'))->toBeTrue()
        ->and($v1->isEffectiveOn('2026-07-01'))->toBeFalse();
});
