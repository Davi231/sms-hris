<?php

use App\Modules\Leave\Actions\AdjustLeaveBalance;
use App\Modules\Leave\Actions\DeactivateLeaveType;
use App\Modules\Leave\Actions\GrantLeaveBalance;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Models\LeaveBalance;
use App\Modules\Leave\Models\LeaveBalanceEntry;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Audit\AuditLog;
use App\Support\Concerns\RecordLockedException;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\LeaveFixtures as F;

/*
| LEV-001 jenis cuti, saldo, dan periode berlaku. Tidak ada jenis atau kuota bawaan; saldo berupa buku mutasi append-only (BR-LEV).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->me = F::worker();
});

afterEach(fn () => Carbon::setTestNow());

it('starts without any leave type', function () {
    expect(LeaveType::count())->toBe(0);
});

it('manages leave types company-wide, deactivated instead of deleted', function () {
    $hr = F::hr();
    $type = F::type(['code' => 'tahunan', 'name' => 'Cuti Tahunan'], $hr);

    expect($type->code)->toBe('TAHUNAN')->and($type->uses_balance)->toBeTrue()->and(AuditLog::where('action', 'leave.type.saved')->count())->toBe(1);

    foreach ([['code' => 'TAHUNAN'], ['code' => 'a b'], ['name' => ' ']] as $bad) {
        expect(fn () => F::type($bad))->toThrow(ValidationException::class);
    }

    $seen = RecordVersion::of($type->fresh());
    app(SaveLeaveType::class)->handle($hr, $type, ['name' => 'Nama Baru', 'requires_attachment' => true], 'u1', $seen);
    expect($type->fresh()->name)->toBe('Nama Baru')->and($type->fresh()->requires_attachment)->toBeTrue()
        ->and(fn () => app(SaveLeaveType::class)->handle($hr, $type->fresh(), ['name' => 'Basi'], 'u2', $seen))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveLeaveType::class)->handle($hr, $type->fresh(), ['code' => 'LAIN'], 'u3'))->toThrow(ValidationException::class)
        ->and(fn () => F::type([], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(fn () => F::type([], F::hr([['site', $this->me['placement']->site_id]])))->toThrow(AuthorizationException::class);

    app(DeactivateLeaveType::class)->handle($hr, $type, 'Diganti', 'd1');
    expect($type->fresh()->status)->toBe('inactive')->and(LeaveType::count())->toBe(1)->and(fn () => F::balance($this->me, $type->fresh()))->toThrow(ValidationException::class);
});

it('grants a balance for a period, once, and never overlapping', function () {
    $type = F::type();
    $balance = F::balance($this->me, $type, 12);

    expect(F::summary($balance))->toBe(['entitled' => 12, 'reserved' => 0, 'used' => 0, 'available' => 12])->and(AuditLog::where('action', 'leave.balance.granted')->sole()->critical)->toBeTrue()
        ->and(fn () => F::balance($this->me, $type, 5))->toThrow(ValidationException::class)
        ->and(fn () => F::balance($this->me, $type, 5, '2026-06-01', '2027-05-31'))->toThrow(ValidationException::class)
        ->and(F::balance($this->me, $type, 6, '2027-01-01', '2027-12-31')->exists)->toBeTrue()
        ->and(fn () => F::balance($this->me, $type, 0, '2028-01-01', '2028-12-31'))->toThrow(ValidationException::class)
        ->and(fn () => F::balance($this->me, $type, 5, '2028-12-31', '2028-01-01'))->toThrow(ValidationException::class)
        ->and(fn () => F::balance($this->me, F::type(['uses_balance' => false])))->toThrow(ValidationException::class);
});

it('grants to several people at once, all or nothing, within scope and never to oneself', function () {
    $type = F::type();
    $other = F::worker();
    $grant = fn ($actor, array $ids, string $key) => app(GrantLeaveBalance::class)->handle($actor, ['employee_ids' => $ids, 'leave_type_id' => $type->id, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'days' => 4, 'reason' => 'Contoh'], $key);
    $local = F::hr([['site', $this->me['placement']->site_id]]);

    expect(fn () => $grant($local, [$this->me['employee']->id, $other['employee']->id], 'g1'))->toThrow(AuthorizationException::class)->and(LeaveBalance::count())->toBe(0);
    expect($grant(F::hr(), [$this->me['employee']->id, $other['employee']->id], 'g2'))->toBe(2)->and($grant(F::hr(), [$this->me['employee']->id], 'g2'))->toBeNull();

    $self = F::hr();
    $third = F::worker();
    $third['employee']->update(['user_id' => $self->id]);
    expect(fn () => $grant($self, [$third['employee']->id], 'g3'))->toThrow(ValidationException::class);
});

it('adjusts with a reason, never below what is already taken, and keeps every movement', function () {
    $type = F::type();
    $balance = F::balance($this->me, $type, 5);
    F::request($this->me, $type, 1, 3); // 3 hari dicadangkan
    $adjust = fn (int $days, string $reason = 'Koreksi', $actor = null) => app(AdjustLeaveBalance::class)->handle($actor ?? F::hr(), $balance, $days, $reason, 'a-'.uniqid());

    expect(fn () => $adjust(-3))->toThrow(ValidationException::class)->and(fn () => $adjust(0))->toThrow(ValidationException::class)->and(fn () => $adjust(1, ' '))->toThrow(ValidationException::class)
        ->and(fn () => $adjust(1, 'x', F::supervisor()))->toThrow(AuthorizationException::class);
    $adjust(-2);
    expect(F::summary($balance))->toBe(['entitled' => 3, 'reserved' => 3, 'used' => 0, 'available' => 0])->and(LeaveBalanceEntry::count())->toBe(3);

    $entry = LeaveBalanceEntry::first();
    expect(fn () => $entry->update(['entitled' => 99]))->toThrow(RecordLockedException::class)->and(fn () => $entry->delete())->toThrow(RecordLockedException::class);
});
