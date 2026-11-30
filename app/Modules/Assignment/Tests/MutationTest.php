<?php

use App\Modules\Assignment\Actions\CancelAssignment;
use App\Modules\Assignment\Actions\ChangeAssignmentEnd;
use App\Modules\Assignment\Actions\MutateAssignment;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Assignment\PlacementReader;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as F;

/*
| ASN-002 mutasi (tutup lama, buat baru, ID employee tetap), perubahan tanggal selesai, pembatalan, dan ASN-004 histori.
| UAT-ASN: mutasi 1 Desember tidak mengubah payroll atau laporan November.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return list<string> kunci galat */
function failed(Closure $attempt): array
{
    try {
        $attempt();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function mutate(Assignment $current, array $slot, array $override = [], $actor = null): ?Assignment
{
    return app(MutateAssignment::class)->handle($actor ?? F::manager(), $current->fresh(),
        F::data($slot, null, $override + ['start_date' => '2026-12-01', 'reason' => 'Kebutuhan operasional']), 'mu-'.uniqid());
}

function changeEnd(Assignment $row, string $end, string $reason = 'Perubahan jadwal'): ?Assignment
{
    return app(ChangeAssignmentEnd::class)->handle(F::manager(), $row->fresh(), $end, $reason, 'en-'.uniqid());
}

function cancel(Assignment $row, string $reason = 'Batal'): ?Assignment
{
    return app(CancelAssignment::class)->handle(F::manager(), $row->fresh(), $reason, 'ca-'.uniqid());
}

describe('mutation', function () {
    it('closes the old placement and opens a new one for the same employee ID', function () {
        $employee = F::employee();
        $old = F::place($employee);
        $employees = Employee::count();
        $target = F::slot();

        $new = mutate($old, $target);

        expect($old->fresh()->end_date->toDateString())->toBe('2026-11-30')->and($old->fresh()->project_id)->not->toBe($new->project_id)
            ->and($new->employee_id)->toBe($employee->id)->and($new->previous_assignment_id)->toBe($old->id)->and($new->project_id)->toBe($target['project']->id)
            ->and($new->start_date->toDateString())->toBe('2026-12-01')->and($new->statusOn())->toBe('planned')->and(Employee::count())->toBe($employees)
            ->and(AssignmentChange::where('assignment_id', $old->id)->where('kind', 'mutated')->sole()->summary['end_date'])->toBe(['before' => '2027-01-31', 'after' => '2026-11-30'])
            ->and(AuditLog::where('action', 'assignment.mutated')->count())->toBe(1);
    });

    it('does not change November when the mutation takes effect on 1 December (UAT-ASN)', function () {
        $employee = F::employee();
        $old = F::place($employee);
        $new = mutate($old, F::slot());
        Carbon::setTestNow('2026-12-15 03:00:00');
        $reader = app(PlacementReader::class);
        $ids = fn (string $date) => $reader->on($employee->id, $date)->pluck('id')->all();

        expect($ids('2026-11-02'))->toBe([$old->id])->and($ids('2026-11-30'))->toBe([$old->id])->and($ids('2026-12-01'))->toBe([$new->id])
            ->and($ids('2026-11-01'))->toBe([])->and($old->fresh()->site_id)->toBe($old->site_id)->and($old->fresh()->position_id)->toBe($old->position_id)
            ->and($old->fresh()->statusOn())->toBe('ended')->and($new->fresh()->statusOn())->toBe('active');
    });

    it('may take effect today, closing the old placement as of yesterday', function () {
        $old = F::place();
        Carbon::setTestNow('2026-11-10 03:00:00');

        $new = mutate($old, F::slot(), ['start_date' => '2026-11-10']);

        expect($old->fresh()->end_date->toDateString())->toBe('2026-11-09')->and($new->statusOn())->toBe('active');
    });

    it('can change only the position, supervisor, or location mode, but not nothing at all', function () {
        $slot = F::slot();
        $old = F::place(null, $slot);
        $same = fn (array $override = []) => mutate($old, $slot, $override);

        expect(failed(fn () => $same(['end_date' => '2027-02-28'])))->toContain('assignment')->and(Assignment::count())->toBe(1)
            ->and($same(['location_mode' => 'mobile'])->location_mode)->toBe('mobile');
    });

    it('refuses bad dates, a missing reason, and leaves the old placement untouched when the new one fails', function (array $override, string $field) {
        $old = F::place();
        $target = F::slot();

        expect(failed(fn () => mutate($old, $target, $override)))->toContain($field)->and(Assignment::count())->toBe(1)
            ->and($old->fresh()->end_date->toDateString())->toBe('2027-01-31');
    })->with([
        'no reason' => [['reason' => ' '], 'reason'],
        'on the first day' => [['start_date' => '2026-11-02'], 'start_date'],
        'after the old end' => [['start_date' => '2027-02-01', 'end_date' => '2027-03-01'], 'start_date'],
        'invalid destination' => [['end_date' => '2029-01-01'], 'end_date'],
    ]);

    it('lets an employee leave a closing project but not enter one', function () {
        $from = F::slot();
        $to = F::slot();
        $old = F::place(null, $from);
        $to['project']->update(['status' => 'closing']);
        expect(failed(fn () => mutate($old, $to)))->toContain('project');

        $to['project']->update(['status' => 'active']);
        $from['project']->update(['status' => 'closing']);
        expect(mutate($old, $to)->exists)->toBeTrue();
    });

    it('does not mutate a cancelled or ended placement', function () {
        $cancelled = F::place();
        $cancelled->update(['cancelled_at' => now()]);
        $ended = F::place(null, null, ['end_date' => '2026-11-05']);
        Carbon::setTestNow('2026-11-20 03:00:00');

        expect(failed(fn () => mutate($cancelled, F::slot())))->toContain('assignment')
            ->and(failed(fn () => mutate($ended, F::slot(), ['start_date' => '2026-11-20'])))->not->toBe([]);
    });
});

describe('end date', function () {
    it('shortens or extends with a reason and records both values', function () {
        $row = F::place();

        expect(failed(fn () => changeEnd($row, '2026-12-31', ' ')))->toContain('reason')
            ->and(changeEnd($row, '2026-12-31')->end_date->toDateString())->toBe('2026-12-31')
            ->and(changeEnd($row, '2027-03-31')->end_date->toDateString())->toBe('2027-03-31')
            ->and(AssignmentChange::where('assignment_id', $row->id)->where('kind', 'ended')->count())->toBe(2)
            ->and(AuditLog::where('action', 'assignment.end_changed')->count())->toBe(2);
    });

    it('can end a placement as of yesterday but never rewrite older days', function () {
        $row = F::place();
        Carbon::setTestNow('2026-11-10 03:00:00');

        expect(failed(fn () => changeEnd($row, '2026-11-08')))->toContain('end_date')
            ->and(changeEnd($row, '2026-11-09')->statusOn())->toBe('ended')
            ->and(failed(fn () => changeEnd($row, '2026-12-31')))->toContain('assignment');
    });

    it('refuses an unchanged date, a date before the start or after the project, and overlap', function () {
        $employee = F::employee();
        $first = F::place($employee, null, ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        F::place($employee, null, ['start_date' => '2027-02-01', 'end_date' => '2027-02-28']);

        expect(failed(fn () => changeEnd($first, '2026-12-31')))->toContain('end_date')
            ->and(failed(fn () => changeEnd($first, '2026-11-30')))->toContain('end_date')
            ->and(failed(fn () => changeEnd($first, '2030-01-01')))->toContain('end_date')
            ->and(failed(fn () => changeEnd($first, '2027-02-01')))->toContain('end_date')
            ->and(changeEnd($first, '2027-01-31')->end_date->toDateString())->toBe('2027-01-31');
    });

    it('only shortens placements on a project that is closing', function () {
        $slot = F::slot();
        $row = F::place(null, $slot);
        $slot['project']->update(['status' => 'closing']);

        expect(failed(fn () => changeEnd($row, '2027-03-31')))->toContain('end_date')
            ->and(changeEnd($row, '2026-11-30')->end_date->toDateString())->toBe('2026-11-30');
    });
});

describe('cancellation', function () {
    it('cancels only a planned placement, with a reason', function () {
        $active = F::place();
        $planned = F::place(null, null, ['start_date' => '2026-12-01']);

        expect(failed(fn () => cancel($active)))->toContain('assignment')->and(failed(fn () => cancel($planned, '')))->toContain('reason')
            ->and(cancel($planned)->statusOn())->toBe('cancelled')->and(Assignment::count())->toBe(2)
            ->and(failed(fn () => cancel($planned)))->toContain('assignment')->and(AuditLog::where('action', 'assignment.cancelled')->count())->toBe(1);
    });

    it('restores the old placement when a planned mutation is cancelled', function () {
        $old = F::place();
        $new = mutate($old, F::slot());

        $result = cancel($new);

        expect($result->restore_outcome)->toBe('restored')->and($old->fresh()->end_date->toDateString())->toBe('2027-01-31')
            ->and(AssignmentChange::where('assignment_id', $old->id)->where('kind', 'restored')->count())->toBe(1);
    });

    it('does not restore the old placement when its project can no longer take it, and says so', function () {
        $from = F::slot();
        $old = F::place(null, $from);
        $new = mutate($old, F::slot());
        $from['project']->update(['status' => 'closing']);

        $result = cancel($new);

        expect($result->restore_outcome)->toBe('skipped')->and($old->fresh()->end_date->toDateString())->toBe('2026-11-30');
    });

    it('does not restore an old placement whose end was changed after the mutation', function () {
        $old = F::place();
        $new = mutate($old, F::slot());
        changeEnd($old, '2026-11-15');

        expect(cancel($new)->restore_outcome)->toBe('skipped')->and($old->fresh()->end_date->toDateString())->toBe('2026-11-15');
    });

    it('cancels a chain from the newest end', function () {
        $first = F::place();
        $second = mutate($first, F::slot());
        $third = mutate($second, F::slot(), ['start_date' => '2027-01-01']);

        expect(failed(fn () => cancel($second)))->toContain('assignment');
        cancel($third);
        expect(cancel($second)->restore_outcome)->toBe('restored')->and($first->fresh()->end_date->toDateString())->toBe('2027-01-31');
    });
});
