<?php

use App\Modules\Shift\Actions\ApplyShiftBulk;
use App\Modules\Shift\BulkPlanner;
use App\Modules\Shift\Models\ShiftEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as F;

/*
| SHF-003 jadwal massal: terapkan ke kelompok (sekali jalan, per orang), override individu dipertahankan (BR-SHF), konflik ditampilkan
| sebelum disimpan. Tanggal 2026-11-02 adalah hari Senin.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
    $this->slot = AssignmentFixtures::slot();
    $this->andi = F::placed($this->slot, AssignmentFixtures::employee(['full_name' => 'Andi']));
    $this->budi = F::placed($this->slot, AssignmentFixtures::employee(['full_name' => 'Budi']));
    $this->morning = F::template();
    $this->night = F::night();
});

afterEach(fn () => Carbon::setTestNow());

function bulk(array $spec = []): array
{
    return $spec + ['from' => F::day(), 'to' => F::day(6), 'mode' => 'shift', 'site_id' => test()->slot['site']->id, 'template_id' => test()->morning->id];
}

function apply(array $spec = [], $actor = null): ?array
{
    return app(ApplyShiftBulk::class)->handle($actor ?? F::admin(), bulk($spec), 'bk-'.uniqid());
}

it('creates drafts for every member on the chosen weekdays, without writing during preview', function () {
    $plan = app(BulkPlanner::class)->plan(F::admin(), bulk(['weekdays' => [1, 2, 3, 4, 5]]));
    expect($plan['counts']['create'])->toBe(10)->and(ShiftEntry::count())->toBe(0);

    $result = apply(['weekdays' => [1, 2, 3, 4, 5]]);
    expect($result['created'])->toBe(10)->and(ShiftEntry::where('source', 'bulk')->where('state', 'draft')->count())->toBe(10)
        ->and(ShiftEntry::whereDate('work_date', F::day(5))->count())->toBe(0);
});

it('keeps individual overrides unless asked to overwrite them, and never touches other people', function () {
    $own = F::draft($this->andi, 1, $this->night);

    $result = apply(['to' => F::day(2)]);
    expect($result['created'])->toBe(5)->and($result['skipped'])->toBe(1)->and($own->fresh()->shift_code)->toBe($this->night->code)->and($own->fresh()->source)->toBe('individual');

    apply(['to' => F::day(2), 'overwrite' => true, 'employee_ids' => [$this->andi->employee_id]]);
    expect($own->fresh()->shift_code)->toBe($this->morning->code)->and($own->fresh()->source)->toBe('bulk')
        ->and(ShiftEntry::where('employee_id', $this->budi->employee_id)->count())->toBe(3);
});

it('replaces an earlier bulk or pattern result, and counts unchanged rows as skipped', function () {
    apply(['to' => F::day()]);
    expect(apply(['to' => F::day(), 'template_id' => $this->night->id])['created'])->toBe(2)->and(ShiftEntry::count())->toBe(2)
        ->and(fn () => apply(['to' => F::day(), 'template_id' => $this->night->id]))->toThrow(ValidationException::class);
});

it('lists conflicts and saves only the rows that fit', function () {
    F::draft($this->andi, 0, $this->night); // 22.00 hari ini sampai 06.00 besok
    $dawn = F::template(['start_time' => '05:00', 'end_time' => '13:00', 'break_start' => null, 'break_minutes' => 0]);
    $plan = app(BulkPlanner::class)->plan(F::admin(), bulk(['from' => F::day(1), 'to' => F::day(1), 'template_id' => $dawn->id]));
    $blocked = collect($plan['rows'])->where('action', 'blocked');

    expect($blocked)->toHaveCount(1)->and($blocked->first()['employee_id'])->toBe($this->andi->employee_id)->and($blocked->first()['errors'])->not->toBeEmpty();
    expect(apply(['from' => F::day(1), 'to' => F::day(1), 'template_id' => $dawn->id]))->toMatchArray(['created' => 1, 'blocked' => 1]);
});

it('skips dates outside a placement and filters the group', function () {
    $this->budi->update(['end_date' => F::day(1)]);

    expect(apply(['to' => F::day(3)])['created'])->toBe(6)
        ->and(app(BulkPlanner::class)->plan(F::admin(), bulk(['position_id' => $this->slot['position'] + 999]))['rows'])->toBe([])
        ->and(app(BulkPlanner::class)->plan(F::admin(), bulk(['project_id' => $this->slot['project']->id, 'site_id' => null, 'to' => F::day()]))['counts']['skip'])->toBe(2);
});

it('writes days off and withdraws published or draft dates', function () {
    apply(['to' => F::day(1), 'mode' => 'off', 'template_id' => null]);
    expect(ShiftEntry::where('kind', 'off')->count())->toBe(4);
    F::publish(0, 0);

    $result = apply(['to' => F::day(1), 'mode' => 'none', 'template_id' => null]);
    expect($result['created'])->toBe(2)->and($result['discarded'])->toBe(2)->and(ShiftEntry::where('kind', 'none')->where('state', 'draft')->count())->toBe(2)
        ->and(ShiftEntry::where('state', 'discarded')->count())->toBe(2);
});

it('is limited to the actor scope and to a sane range', function () {
    $otherSlot = AssignmentFixtures::slot();
    F::placed($otherSlot);
    $local = F::editor([['site', $this->slot['site']->id]]);

    expect(apply(['to' => F::day()], $local)['created'])->toBe(2)
        ->and(app(BulkPlanner::class)->plan($local, bulk(['site_id' => $otherSlot['site']->id]))['rows'])->toBe([])
        ->and(fn () => apply([], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(BulkPlanner::class)->plan(O::user([]), bulk()))->toThrow(AuthorizationException::class)
        ->and(fn () => apply(['to' => F::day(90)]))->toThrow(ValidationException::class)
        ->and(fn () => apply(['site_id' => null]))->toThrow(ValidationException::class)
        ->and(fn () => apply(['template_id' => null]))->toThrow(ValidationException::class)
        ->and(fn () => apply(['mode' => 'semua']))->toThrow(ValidationException::class);
});

it('refuses a stale preview and a repeated key', function () {
    $actor = F::admin();
    $seen = app(BulkPlanner::class)->plan($actor, bulk(['to' => F::day()]))['version'];
    F::draft($this->andi, 0, $this->night);

    expect(fn () => app(ApplyShiftBulk::class)->handle($actor, bulk(['to' => F::day()]), 'k1', $seen))->toThrow(ValidationException::class)
        ->and(app(ApplyShiftBulk::class)->handle($actor, bulk(['to' => F::day()]), 'k2')['created'])->toBe(1)
        ->and(app(ApplyShiftBulk::class)->handle($actor, bulk(['to' => F::day()]), 'k2'))->toBeNull();
});
