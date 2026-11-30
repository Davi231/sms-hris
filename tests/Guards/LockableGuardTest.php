<?php

use App\Support\Concerns\RecordLockedException;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Models\LockablePeriod;

/*
| GUARD 4 — Model/periode terkunci (Lockable) menolak update() langsung
| (PRD aturan 8). Koreksi lewat adjustment atau pembukaan ulang terkendali.
|
| BATAS: query builder massal (Model::query()->update()) melewati event model dan
| tidak tertangkap di sini; jangan dipakai pada model Lockable.
| PERLU DIPERLUAS: saat PAY (periode payroll) dan CTR (kontrak final) ada, ganti
| model uji dengan model nyata dan tambahkan pembukaan ulang terkendali beserta audit.
*/

beforeEach(function () {
    Schema::create('guard_lockable_periods', function ($table) {
        $table->id();
        $table->string('name');
        $table->timestamp('locked_at')->nullable();
    });
});

it('allows updates while the record is not locked', function () {
    $period = LockablePeriod::create(['name' => 'Nov 2026']);

    $period->update(['name' => 'November 2026']);

    expect($period->fresh()->name)->toBe('November 2026')->and($period->isLocked())->toBeFalse();
});

it('rejects a direct update after locking and keeps the stored data', function () {
    $period = LockablePeriod::create(['name' => 'Nov 2026']);
    $period->lock();

    expect($period->isLocked())->toBeTrue();
    expect(fn () => $period->update(['name' => 'diubah']))->toThrow(RecordLockedException::class);

    expect(LockablePeriod::find($period->id)->name)->toBe('Nov 2026');
});

it('rejects deleting a locked record', function () {
    $period = LockablePeriod::create(['name' => 'Nov 2026']);
    $period->lock();

    expect(fn () => $period->delete())->toThrow(RecordLockedException::class);
    expect(LockablePeriod::count())->toBe(1);
});

it('cannot be unlocked by editing the lock column directly', function () {
    $period = LockablePeriod::create(['name' => 'Nov 2026']);
    $period->lock();

    expect(fn () => $period->update(['locked_at' => null]))->toThrow(RecordLockedException::class);
    expect(LockablePeriod::find($period->id)->isLocked())->toBeTrue();
});

it('also rejects a stale instance that was loaded before the lock', function () {
    $stale = LockablePeriod::create(['name' => 'Nov 2026']);
    LockablePeriod::find($stale->id)->lock();

    expect(fn () => $stale->fresh()->update(['name' => 'diubah']))->toThrow(RecordLockedException::class);
});
