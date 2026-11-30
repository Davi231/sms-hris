<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Manpower\FulfillmentReader;
use App\Modules\Project\Models\ProjectQuota;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ManpowerFixtures as F;
use Tests\Support\ProjectFixtures;

/*
| MAN-003 pemenuhan (H.1): kekurangan = max(0, kuota disahkan − penempatan berjalan unik pada posisi/site); persentase = terisi/kuota; kuota nol = N/A.
| Keputusan pemilik proyek: kuota "semua site" dan kuota per site untuk jabatan sama TIDAK boleh dicampur.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> baris pemenuhan untuk slot itu */
function manLine(array $slot, ?string $on = null, bool $perSite = true): ?array
{
    return app(FulfillmentReader::class)->lines($slot['project'], $on ?? AssignmentFixtures::day())
        ->first(fn (array $l) => $l['position_id'] === $slot['position'] && $l['site_id'] === ($perSite ? $slot['site']->id : null));
}

it('shows a shortage of 2 for a quota of 10 with eight valid placements, ignoring people not yet active (UAT-MAN)', function () {
    $slot = F::slot(10);
    F::fill($slot, 8);
    F::fill($slot, 1, ['start_date' => AssignmentFixtures::day(5)]);           // belum aktif
    F::fill($slot, 1)[0]->update(['cancelled_at' => now()]);

    expect(manLine($slot))->toMatchArray(['quota' => 10, 'filled' => 8, 'shortage' => 2, 'fulfillment' => 80.0, 'overfill' => 0, 'state' => 'ok']);
    expect(manLine($slot, AssignmentFixtures::day(5)))->toMatchArray(['filled' => 9, 'shortage' => 1]);
});

it('stops counting a placement after it ends and reads the quota in force on the date', function () {
    $slot = F::slot(3);
    F::fill($slot, 2, ['end_date' => AssignmentFixtures::day(10)]);
    ProjectFixtures::quota($slot['project'], $slot['position'], 5, AssignmentFixtures::day(20), $slot['site']->id);

    expect(manLine($slot, AssignmentFixtures::day(10)))->toMatchArray(['quota' => 3, 'filled' => 2, 'shortage' => 1])
        ->and(manLine($slot, AssignmentFixtures::day(11)))->toMatchArray(['quota' => 3, 'filled' => 0, 'shortage' => 3])
        ->and(manLine($slot, AssignmentFixtures::day(25)))->toMatchArray(['quota' => 5, 'shortage' => 5]);
});

it('counts each employee once', function () {
    SystemParameter::create(['key' => 'asn.allow_multi_assignment', 'version' => 1, 'value' => true, 'effective_from' => '2026-01-01', 'status' => 'approved']);
    $slot = F::slot(5, perSite: false);
    $second = AssignmentFixtures::slot();
    AssignmentFixtures::link($slot['project'], $second['site']);
    $employee = AssignmentFixtures::employee();
    AssignmentFixtures::place($employee, $slot);
    AssignmentFixtures::place($employee, ['project' => $slot['project'], 'site' => $second['site'], 'position' => $slot['position']]);

    expect(manLine($slot, perSite: false))->toMatchArray(['filled' => 1, 'shortage' => 4]);
});

it('counts a project-wide quota across sites, and a site quota only on its site', function () {
    $wide = F::slot(5, perSite: false);
    $other = AssignmentFixtures::slot();
    AssignmentFixtures::link($wide['project'], $other['site']);
    F::fill($wide, 1);
    F::fill(['site' => $other['site']] + $wide, 2);
    $perSite = F::slot(5);
    F::fill($perSite, 1);
    AssignmentFixtures::link($perSite['project'], $other['site']);
    F::fill(['site' => $other['site']] + $perSite, 2);

    expect(manLine($wide, perSite: false)['filled'])->toBe(3)->and(manLine($perSite)['filled'])->toBe(1)
        // penempatan di site tanpa kuota tetap terlihat, dengan kuota belum tersedia (bukan nol)
        ->and(manLine(['site' => $other['site']] + $perSite))->toMatchArray(['quota' => null, 'filled' => 2, 'shortage' => null, 'fulfillment' => null, 'state' => 'no_quota']);
});

it('shows N/A for a zero quota and counts overfill', function () {
    $zero = F::slot(0);
    $over = F::slot(1);
    F::fill($zero, 1);
    F::fill($over, 3);

    expect(manLine($zero))->toMatchArray(['quota' => 0, 'filled' => 1, 'shortage' => 0, 'fulfillment' => null, 'overfill' => 1, 'state' => 'ok'])
        ->and(manLine($over))->toMatchArray(['shortage' => 0, 'fulfillment' => 300.0, 'overfill' => 2]);
});

it('adds up the open seats of approved and submitted requests', function () {
    $slot = F::slot(10);
    F::approved($slot, ['quantity' => 3]);
    $creator = F::manager();
    F::submit(F::draft($slot, ['quantity' => 2], $creator), $creator);
    F::draft($slot, ['quantity' => 4]); // draf belum dihitung

    expect(manLine($slot, AssignmentFixtures::day(7))['requested'])->toBe(5);
});

it('never counts a seat or a person twice when a request has no site and there is no quota', function () {
    $slot = F::slot(null);
    F::fill($slot, 1);
    F::approved($slot, ['quantity' => 2, 'overfill_reason' => 'Belum ada kuota', 'site_id' => null]);
    F::approved($slot, ['quantity' => 3, 'overfill_reason' => 'Belum ada kuota']);
    $lines = app(FulfillmentReader::class)->lines($slot['project'], AssignmentFixtures::day(7))->where('position_id', $slot['position']);

    expect($lines->sum('filled'))->toBe(1)->and($lines->sum('requested'))->toBe(5); // belum ada penautan, jadi seluruh 2 + 3 kursi masih diminta
});

describe('quota mixing', function () {
    it('refuses a per-site quota next to a project-wide one, and the reverse', function () {
        $wide = F::slot(5, perSite: false);
        $perSite = F::slot(5);

        expect(fn () => ProjectFixtures::quota($wide['project'], $wide['position'], 2, null, $wide['site']->id))->toThrow(ValidationException::class)
            ->and(fn () => ProjectFixtures::quota($perSite['project'], $perSite['position'], 2))->toThrow(ValidationException::class)
            // jabatan lain bebas memakai cara lain
            ->and(ProjectFixtures::quota($wide['project'], ProjectFixtures::position('LAIN'), 2, null, $wide['site']->id)->status)->toBe('active');
    });

    it('allows switching from project-wide to per-site by setting the old one to zero from that date', function () {
        $wide = F::slot(5, perSite: false);
        $from = AssignmentFixtures::day(10);
        ProjectFixtures::quota($wide['project'], $wide['position'], 0, $from);

        expect(ProjectFixtures::quota($wide['project'], $wide['position'], 2, $from, $wide['site']->id)->status)->toBe('active')
            ->and(fn () => ProjectFixtures::quota($wide['project'], $wide['position'], 1, AssignmentFixtures::day(30), null))->toThrow(ValidationException::class)
            ->and(manLine($wide, $from)['quota'])->toBe(2)->and(manLine($wide, $from, perSite: false))->toBeNull()
            ->and(manLine($wide, AssignmentFixtures::day(1), perSite: false)['quota'])->toBe(5);
    });

    it('marks existing mixed data as not computable instead of guessing a formula', function () {
        $slot = F::slot(4);
        ProjectQuota::create(['project_id' => $slot['project']->id, 'position_id' => $slot['position'], 'site_id' => null, 'slot_key' => $slot['position'].':0',
            'version' => 1, 'quota' => 10, 'effective_from' => AssignmentFixtures::day(), 'status' => 'active']);
        F::fill($slot, 1);

        expect(manLine($slot))->toMatchArray(['quota' => 4, 'filled' => 1, 'shortage' => null, 'fulfillment' => null, 'state' => 'mixed'])
            ->and(manLine($slot, perSite: false))->toMatchArray(['quota' => 10, 'shortage' => null, 'state' => 'mixed']);
    });
});
