<?php

use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Assignment\PlacementCheck;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\ProjectFixtures;

/*
| EX-MAN "overfill perlu izin": penempatan yang melampaui kuota disahkan ditolak, kecuali pemegang MAN.review memberi alasan.
| Tanpa kuota = tidak dibatasi. Berlaku untuk penempatan baru, mutasi, perpanjangan, dan pemulihan mutasi.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

function manBlocked(Closure $attempt): bool
{
    try {
        $attempt();
    } catch (ValidationException $e) {
        return array_key_exists('overfill', $e->errors());
    }

    return false;
}

it('refuses a placement into a full or zero quota, and leaves slots without a quota alone', function () {
    $full = F::slot(1);
    A::place(null, $full);

    expect(manBlocked(fn () => A::place(null, $full)))->toBeTrue()->and(manBlocked(fn () => A::place(null, F::slot(0))))->toBeTrue()
        ->and(A::place(null, F::slot(null))->exists)->toBeTrue()->and(Assignment::count())->toBe(2);
});

it('lets a MAN.review holder exceed it only with a reason, and records it', function () {
    $slot = F::slot(1);
    A::place(null, $slot);
    $reviewer = F::overfiller();

    expect(manBlocked(fn () => A::place(null, $slot, [], $reviewer)))->toBeTrue()
        ->and(manBlocked(fn () => A::place(null, $slot, ['overfill_reason' => 'Serah terima'], A::manager())))->toBeTrue();

    $row = A::place(null, $slot, ['overfill_reason' => 'Serah terima'], $reviewer);

    expect(AssignmentChange::where('assignment_id', $row->id)->sole()->summary['overfill_reason'])->toBe('Serah terima')
        ->and(AuditLog::where('action', 'assignment.created')->latest('id')->first()->metadata['overfill_reason'])->toBe('Serah terima');
});

it('counts the whole period, including later placements and later quota changes', function () {
    $slot = F::slot(1);
    A::place(null, $slot, ['start_date' => A::day(30), 'end_date' => A::day(60)]);

    expect(manBlocked(fn () => A::place(null, $slot, ['end_date' => A::day(30)])))->toBeTrue()
        ->and(A::place(null, $slot, ['end_date' => A::day(29)])->exists)->toBeTrue();

    $shrinking = F::slot(2);
    A::place(null, $shrinking);
    ProjectFixtures::quota($shrinking['project'], $shrinking['position'], 1, A::day(20), $shrinking['site']->id);
    expect(manBlocked(fn () => A::place(null, $shrinking)))->toBeTrue()->and(A::place(null, $shrinking, ['end_date' => A::day(19)])->exists)->toBeTrue();
});

it('counts a project-wide quota across sites', function () {
    $slot = F::slot(1, perSite: false);
    $other = A::slot();
    A::link($slot['project'], $other['site']);
    A::place(null, $slot);

    expect(manBlocked(fn () => A::place(null, ['site' => $other['site']] + $slot)))->toBeTrue();
});

it('applies to a transfer into a full slot, but not to a change inside the same seat', function () {
    $full = F::slot(1);
    A::place(null, $full);
    $row = A::place(null, F::slot(5));
    $mutate = fn (Assignment $from, array $slot, array $extra = []) => app(MutateAssignment::class)->handle(A::manager(), $from->fresh(),
        A::data($slot, null, $extra + ['start_date' => A::day(10), 'reason' => 'Rotasi']), 'm-'.uniqid());

    expect(manBlocked(fn () => $mutate($row, $full)))->toBeTrue()->and($row->fresh()->end_date->toDateString())->toBe(A::day(90));

    $seated = Assignment::query()->where('project_id', $full['project']->id)->sole();
    expect($mutate($seated, $full, ['location_mode' => 'mobile'])->location_mode)->toBe('mobile');
});

it('applies when extending, not when shortening', function () {
    $slot = F::slot(1);
    $first = A::place(null, $slot, ['end_date' => A::day(10)]);
    A::place(null, $slot, ['start_date' => A::day(20)]);
    $change = fn (string $end, $actor = null, ?string $why = null) => app(ChangeAssignmentEnd::class)->handle($actor ?? A::manager(), $first->fresh(), $end, 'Ubah', 'e-'.uniqid(), $why);

    expect($change(A::day(19))->end_date->toDateString())->toBe(A::day(19))->and(manBlocked(fn () => $change(A::day(25))))->toBeTrue()
        ->and($change(A::day(25), F::overfiller(), 'Serah terima')->end_date->toDateString())->toBe(A::day(25))
        ->and($change(A::day(12))->end_date->toDateString())->toBe(A::day(12));
});

it('does not restore a cancelled transfer into a seat that was refilled', function () {
    $from = F::slot(1);
    $old = A::place(null, $from);
    $new = app(MutateAssignment::class)->handle(A::manager(), $old, A::data(F::slot(5), null, ['start_date' => A::day(10), 'reason' => 'Rotasi']), 'm1');
    A::place(null, $from, ['start_date' => A::day(10)]);

    $result = app(CancelAssignment::class)->handle(A::manager(), $new, 'Batal', 'c1');

    expect($result->restore_outcome)->toBe('skipped')->and($old->fresh()->end_date->toDateString())->toBe(A::day(9));
});

it('shows the refusal in the preview', function () {
    $slot = F::slot(1);
    A::place(null, $slot);

    expect(app(PlacementCheck::class)->conflicts(A::manager(), A::data($slot, A::employee())))->toHaveKey('overfill');
});
