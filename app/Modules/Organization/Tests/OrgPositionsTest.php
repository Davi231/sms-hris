<?php

use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\OrgGraph;
use App\Modules\Organization\OrgReferences;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrgFixtures as F;

/*
| ORG-002 jabatan: kode unik, relasi unit dan level, efektif bertanggal, approval, tidak dihapus.
*/

beforeEach(fn () => F::boot());

it('creates a position as a draft linked to an active unit with a level, effective only after approval', function () {
    $unit = F::unit('UNI');
    $hr = F::hr();

    $draft = F::positionDraft($hr, ['code' => 'mgr-01', 'name' => 'Manager', 'unit_id' => $unit->id, 'level' => 5]);

    expect($draft->status)->toBe('draft')->and($draft->position->code)->toBe('MGR-01')->and($draft->level)->toBe(5)->and($draft->unit_id)->toBe($unit->id)
        ->and(app(OrgGraph::class)->positionVersionOn($draft->position_id, BusinessDate::now()))->toBeNull();

    F::approve($hr, $draft);
    expect(app(OrgGraph::class)->positionVersionOn($draft->position_id, BusinessDate::now())->name)->toBe('Manager');
});

it('rejects duplicate or malformed codes, bad levels, inactive units and past dates', function (array $data) {
    $unit = F::unit('UNX');
    F::position('DUPE', $unit->id);

    expect(fn () => F::positionDraft(F::hr(), $data + ['unit_id' => $unit->id, 'name' => 'x']))->toThrow(ValidationException::class);
})->with([
    'duplicate code' => [['code' => 'dupe']],
    'bad code' => [['code' => 'a b']],
    'level zero' => [['code' => 'LV0', 'level' => 0]],
    'level too high' => [['code' => 'LV1', 'level' => 100]],
    'blank name' => [['code' => 'BLK', 'name' => ' ']],
    'past date' => [['code' => 'PST', 'effective_from' => '2020-01-01']],
    'unknown unit' => [['code' => 'UNK', 'unit_id' => 9999]],
]);

it('changes a position by a new effective-dated version without touching the old one', function () {
    $a = F::unit('PA');
    $b = F::unit('PB');
    $position = F::position('MOVE', $a->id, ['level' => 2]);
    $hr = F::hr();

    F::approve($hr, F::positionDraft($hr, ['name' => 'Jabatan MOVE', 'unit_id' => $b->id, 'level' => 4, 'effective_from' => F::today(6)], $position));

    $graph = app(OrgGraph::class);
    expect($graph->positionVersionOn($position->id, BusinessDate::now())->unit_id)->toBe($a->id)->and($graph->positionVersionOn($position->id, BusinessDate::now())->level)->toBe(2)
        ->and($graph->positionVersionOn($position->id, BusinessDate::now()->addDays(6))->unit_id)->toBe($b->id)->and($graph->positionVersionOn($position->id, BusinessDate::now()->addDays(6))->level)->toBe(4);
});

it('refuses to deactivate a position that other modules still reference', function () {
    $unit = F::unit('REFP');
    $position = F::position('REFPOS', $unit->id);
    app(OrgReferences::class)->register('position', fn (int $id) => $id === $position->id ? 2 : 0);

    expect(fn () => F::positionDraft(F::hr(), ['name' => 'x', 'unit_id' => $unit->id, 'is_active' => false, 'effective_from' => F::today(1)], $position))->toThrow(ValidationException::class);
});

it('needs the right permissions and scope; the maker cannot approve', function () {
    $unit = F::unit('SCP');
    $other = F::unit('OTH');
    $scoped = F::hr([['unit', $unit->id]]);

    expect(F::positionDraft($scoped, ['code' => 'IN-SCOPE', 'name' => 'x', 'unit_id' => $unit->id])->status)->toBe('draft')
        ->and(fn () => F::positionDraft($scoped, ['code' => 'OUT-SCOPE', 'name' => 'x', 'unit_id' => $other->id]))->toThrow(AuthorizationException::class)
        ->and(fn () => F::positionDraft(F::user(['ORG.view']), ['code' => 'NOPE', 'name' => 'x', 'unit_id' => $unit->id]))->toThrow(AuthorizationException::class);

    $both = F::user(['ORG.view', 'ORG.create', 'ORG.update', 'ORG.submit', 'ORG.approve']);
    $draft = F::positionDraft($both, ['code' => 'SELF', 'name' => 'x', 'unit_id' => $unit->id]);
    $request = app(SubmitOrgChange::class)->handle($both, $draft, 's1');
    expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class);
});

it('keeps positions after deactivation (no hard delete)', function () {
    $unit = F::unit('KEEP');
    $position = F::position('KEEPPOS', $unit->id);
    $hr = F::hr();
    F::approve($hr, F::positionDraft($hr, ['name' => 'x', 'unit_id' => $unit->id, 'is_active' => false, 'effective_from' => F::today(1)], $position));

    expect(OrgPosition::count())->toBe(1)->and(app(OrgGraph::class)->positionVersionOn($position->id, BusinessDate::now()->addDay())->is_active)->toBeFalse();
});
