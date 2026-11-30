<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Organization\Actions\SaveUnitChange;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Modules\Organization\OrgGraph;
use App\Modules\Organization\OrgReferences;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrgFixtures as F;

/*
| ORG-001 master unit (departemen internal vs kelompok layanan), efektif bertanggal, WF Draft -> Active -> Inactive, approval,
| siklus hierarki, kedalaman, dan unit yang masih dirujuk tidak dinonaktifkan (EX-ORG).
*/

beforeEach(fn () => F::boot());

describe('create and approval', function () {
    it('creates a unit as a draft that has no effect until approved', function () {
        $hr = F::hr();

        $version = F::unitDraft($hr, ['code' => 'hr-dept', 'name' => 'Human Resources']);

        expect($version->status)->toBe('draft')->and($version->version)->toBe(1)->and($version->unit->code)->toBe('HR-DEPT')->and($version->unit->type)->toBe('department')
            ->and(app(OrgGraph::class)->unitVersionOn($version->unit_id, BusinessDate::now()))->toBeNull()
            ->and(AuditLog::where('action', 'org.unit.saved')->sole()->critical)->toBeTrue();
    });

    it('distinguishes an internal department from a service group', function () {
        $hr = F::hr();
        $group = F::unitDraft($hr, ['code' => 'FACILITY', 'name' => 'Facility', 'type' => 'service_group']);

        expect($group->unit->type)->toBe('service_group');
        expect(fn () => F::unitDraft($hr, ['code' => 'XYZ', 'name' => 'Salah', 'type' => 'klien']))->toThrow(ValidationException::class);
    });

    it('goes Draft -> In review -> Active through a second person, and only then takes effect', function () {
        $hr = F::hr();
        $manager = F::manager();
        $version = F::unitDraft($hr, ['code' => 'FIN', 'name' => 'Finance', 'effective_from' => F::today(3)]);

        $request = app(SubmitOrgChange::class)->handle($hr, $version, 's1');
        expect($version->fresh()->status)->toBe('in_review')->and($request->transaction_type)->toBe('org.unit');

        app(ApprovalEngine::class)->decide($request, $manager, 'approve', null, 'd1');

        $active = $version->fresh();
        expect($active->status)->toBe('active')->and($active->approved_by)->toBe($manager->id);
        $graph = app(OrgGraph::class);
        expect($graph->unitVersionOn($active->unit_id, BusinessDate::now()))->toBeNull()
            ->and($graph->unitVersionOn($active->unit_id, BusinessDate::now()->addDays(3))->name)->toBe('Finance');
    });

    it('does not let the maker approve their own change', function () {
        $both = F::user(['ORG.view', 'ORG.create', 'ORG.update', 'ORG.submit', 'ORG.approve']);
        $version = F::unitDraft($both, ['code' => 'OPS', 'name' => 'Operations']);
        $request = app(SubmitOrgChange::class)->handle($both, $version, 's1');

        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class)
            ->and($version->fresh()->status)->toBe('in_review');
    });

    it('records rejection and return, and a returned draft can be edited in place and resubmitted', function () {
        $hr = F::hr();
        $manager = F::manager();
        $v = F::unitDraft($hr, ['code' => 'LEGAL', 'name' => 'Legal']);
        $request = app(SubmitOrgChange::class)->handle($hr, $v, 's1');

        app(ApprovalEngine::class)->decide($request, $manager, 'return', 'Nama kurang jelas', 'd1');
        expect($v->fresh()->status)->toBe('returned');

        $edited = F::unitDraft($hr, ['name' => 'Legal & Compliance'], $v->unit);
        expect($edited->id)->toBe($v->id)->and($edited->status)->toBe('draft')->and($edited->name)->toBe('Legal & Compliance');

        $second = app(SubmitOrgChange::class)->handle($hr, $edited, 's2');
        app(ApprovalEngine::class)->decide($second, $manager, 'reject', 'Tidak jadi', 'd2');
        expect($edited->fresh()->status)->toBe('rejected')->and(app(OrgGraph::class)->unitVersionOn($v->unit_id, BusinessDate::now()))->toBeNull();
    });

    it('refuses a change while it is awaiting approval', function () {
        $hr = F::hr();
        $v = F::unitDraft($hr, ['code' => 'IT', 'name' => 'IT']);
        app(SubmitOrgChange::class)->handle($hr, $v, 's1');

        expect(fn () => F::unitDraft($hr, ['name' => 'IT Baru'], $v->unit))->toThrow(ValidationException::class);
    });

    it('needs ORG.create, ORG.update and ORG.submit; scope limits where a unit may be created', function () {
        expect(fn () => F::unitDraft(F::user(['ORG.view']), ['code' => 'X1', 'name' => 'X']))->toThrow(AuthorizationException::class);

        $parent = F::unit('PARENT');
        $other = F::unit('OTHER');
        $scoped = F::hr([['unit', $parent->id]]);

        expect(F::unitDraft($scoped, ['code' => 'CHILD', 'name' => 'Child', 'parent_unit_id' => $parent->id])->status)->toBe('draft')
            ->and(fn () => F::unitDraft($scoped, ['code' => 'ELSEWHERE', 'name' => 'Elsewhere', 'parent_unit_id' => $other->id]))->toThrow(AuthorizationException::class);

        $noSubmit = F::user(['ORG.view', 'ORG.create', 'ORG.update']);
        $v = F::unitDraft($noSubmit, ['code' => 'NS', 'name' => 'No Submit']);
        expect(fn () => app(SubmitOrgChange::class)->handle($noSubmit, $v, 's1'))->toThrow(AuthorizationException::class);
    });

    it('runs once for the same idempotency key', function () {
        $hr = F::hr();
        $data = ['code' => 'ONCE', 'name' => 'Once', 'type' => 'department', 'effective_from' => F::today()];

        $first = app(SaveUnitChange::class)->handle($hr, null, $data, 'same');
        $second = app(SaveUnitChange::class)->handle($hr, null, $data, 'same');

        expect($first)->not->toBeNull()->and($second)->toBeNull()->and(OrgUnit::count())->toBe(1);
    });
});

describe('validation', function () {
    it('rejects bad or duplicate codes, blank names and past dates', function (array $data) {
        F::unit('TAKEN');

        expect(fn () => F::unitDraft(F::hr(), $data))->toThrow(ValidationException::class);
    })->with([
        'too short' => [['code' => 'A', 'name' => 'x']],
        'bad characters' => [['code' => 'ab cd!', 'name' => 'x']],
        'duplicate (case-insensitive)' => [['code' => 'taken', 'name' => 'x']],
        'blank name' => [['code' => 'NEWONE', 'name' => '  ']],
        'past date' => [['code' => 'NEWTWO', 'name' => 'x', 'effective_from' => '2020-01-01']],
        'garbage date' => [['code' => 'NEWTHREE', 'name' => 'x', 'effective_from' => 'bukan tanggal']],
    ]);

    it('rejects a parent that does not exist or is not active on the effective date', function () {
        $draftOnly = F::unitDraft(F::hr(), ['code' => 'NOTYET', 'name' => 'Not yet'])->unit;

        expect(fn () => F::unitDraft(F::hr(), ['code' => 'KID1', 'name' => 'Kid', 'parent_unit_id' => 9999]))->toThrow(ValidationException::class)
            ->and(fn () => F::unitDraft(F::hr(), ['code' => 'KID2', 'name' => 'Kid', 'parent_unit_id' => $draftOnly->id]))->toThrow(ValidationException::class);
    });

    it('rejects two changes of the same unit on the same effective date', function () {
        $unit = F::unit('DUP');
        $hr = F::hr();
        $v2 = F::unitDraft($hr, ['name' => 'Dup 2', 'effective_from' => F::today(5)], $unit);
        F::approve($hr, $v2);

        expect(fn () => F::unitDraft($hr, ['name' => 'Dup 3', 'effective_from' => F::today(5)], $unit))->toThrow(ValidationException::class);
    });
});

describe('hierarchy cycle (UAT-ORG)', function () {
    it('rejects a unit under itself, a direct cycle and an indirect cycle', function () {
        $a = F::unit('AAA');
        $b = F::unit('BBB', $a->id);
        $c = F::unit('CCC', $b->id);
        $hr = F::hr();

        expect(fn () => F::unitDraft($hr, ['name' => 'Aaa', 'parent_unit_id' => $a->id, 'effective_from' => F::today(1)], $a))->toThrow(ValidationException::class)
            ->and(fn () => F::unitDraft($hr, ['name' => 'Aaa', 'parent_unit_id' => $b->id, 'effective_from' => F::today(1)], $a))->toThrow(ValidationException::class)
            ->and(fn () => F::unitDraft($hr, ['name' => 'Aaa', 'parent_unit_id' => $c->id, 'effective_from' => F::today(1)], $a))->toThrow(ValidationException::class);
        expect(OrgUnitVersion::where('unit_id', $a->id)->count())->toBe(1);
    });

    it('rejects a cycle that only appears on a future effective date', function () {
        $a = F::unit('FUA');
        $c = F::unit('FUC');
        $hr = F::hr();
        $cUnderA = F::unitDraft($hr, ['name' => 'Fuc', 'parent_unit_id' => $a->id, 'effective_from' => F::today(10)], $c);
        F::approve($hr, $cUnderA);

        // A di bawah C mulai hari ke-5: pada hari ke-10 C di bawah A -> siklus.
        expect(fn () => F::unitDraft($hr, ['name' => 'Fua', 'parent_unit_id' => $c->id, 'effective_from' => F::today(5)], $a))->toThrow(ValidationException::class);
    });

    it('re-checks at approval so two conflicting pending changes cannot both be approved', function () {
        $a = F::unit('RCA');
        $b = F::unit('RCB');
        $hr = F::hr();
        $manager = F::manager();
        $aUnderB = F::unitDraft($hr, ['name' => 'Rca', 'parent_unit_id' => $b->id, 'effective_from' => F::today(2)], $a);
        $bUnderA = F::unitDraft($hr, ['name' => 'Rcb', 'parent_unit_id' => $a->id, 'effective_from' => F::today(2)], $b); // masih draf: lolos pemeriksaan simpan
        $r1 = app(SubmitOrgChange::class)->handle($hr, $aUnderB, 's1');

        expect(fn () => app(SubmitOrgChange::class)->handle($hr, $bUnderA, 's2'))->toThrow(ValidationException::class); // in_review ikut dihitung

        // Jalan pintas: ajukan langsung lewat engine tanpa pemeriksaan simpan, lalu setujui keduanya.
        $r2 = app(ApprovalEngine::class)->submit($bUnderA->fresh(), 'org.unit', $hr, 'RCB', 'raw-1');
        app(ApprovalEngine::class)->decide($r1, $manager, 'approve', null, 'd1');

        expect(fn () => app(ApprovalEngine::class)->decide($r2, $manager, 'approve', null, 'd2'))->toThrow(ValidationException::class);
        expect($r2->fresh()->status)->toBe('in_review')->and($bUnderA->fresh()->status)->toBe('in_review')->and($r1->fresh()->status)->toBe('approved')->and($aUnderB->fresh()->status)->toBe('active');
    });

    it('limits hierarchy depth to the configured maximum', function () {
        SystemParameter::create(['key' => 'org.max_depth', 'value' => 2, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        $a = F::unit('DEP1');
        $b = F::unit('DEP2', $a->id);

        expect(fn () => F::unitDraft(F::hr(), ['code' => 'DEP3', 'name' => 'Terlalu dalam', 'parent_unit_id' => $b->id]))->toThrow(ValidationException::class);
    });
});

describe('versions and history', function () {
    it('keeps the old version for earlier dates when a change takes effect later', function () {
        $unit = F::unit('HIST', null, ['name' => 'Lama']);
        $hr = F::hr();
        $change = F::unitDraft($hr, ['name' => 'Baru', 'effective_from' => F::today(7)], $unit);
        F::approve($hr, $change);

        $graph = app(OrgGraph::class);
        expect($graph->unitVersionOn($unit->id, BusinessDate::now())->name)->toBe('Lama')
            ->and($graph->unitVersionOn($unit->id, BusinessDate::now()->addDays(6))->name)->toBe('Lama')
            ->and($graph->unitVersionOn($unit->id, BusinessDate::now()->addDays(7))->name)->toBe('Baru')
            ->and(OrgUnitVersion::where('unit_id', $unit->id)->pluck('status')->all())->toBe(['active', 'active']);
    });

    it('moves a unit under another parent from the effective date only', function () {
        $old = F::unit('OLDP');
        $new = F::unit('NEWP');
        $kid = F::unit('KID', $old->id);
        $hr = F::hr();
        F::approve($hr, F::unitDraft($hr, ['name' => 'Kid', 'parent_unit_id' => $new->id, 'effective_from' => F::today(4)], $kid));

        $graph = app(OrgGraph::class);
        expect($graph->unitVersionOn($kid->id, BusinessDate::now())->parent_unit_id)->toBe($old->id)->and($graph->unitVersionOn($kid->id, BusinessDate::now()->addDays(4))->parent_unit_id)->toBe($new->id)
            ->and($graph->descendants($old->id, BusinessDate::now()))->toBe([$kid->id])->and($graph->descendants($old->id, BusinessDate::now()->addDays(5)))->toBe([]);
    });
});

describe('deactivation and references (EX-ORG)', function () {

    it('is blocked by an active child unit', function () {
        $unit = F::unit('PAR');
        F::unit('CHD', $unit->id);

        expect(fn () => F::unitDraft(F::hr(), ['name' => 'Par', 'is_active' => false, 'effective_from' => F::today(1)], $unit))->toThrow(ValidationException::class);
    });

    it('is blocked by an active position, and allowed once the position is deactivated first', function () {
        $unit = F::unit('POSU');
        $position = F::position('POS1', $unit->id);
        $hr = F::hr();

        expect(fn () => F::unitDraft($hr, ['name' => 'Posu', 'is_active' => false, 'effective_from' => F::today(1)], $unit))->toThrow(ValidationException::class);

        F::approve($hr, F::positionDraft($hr, ['name' => 'Jabatan POS1', 'unit_id' => $unit->id, 'is_active' => false, 'effective_from' => F::today(1)], $position));

        expect(F::unitDraft($hr, ['name' => 'Posu', 'is_active' => false, 'effective_from' => F::today(1)], $unit)->status)->toBe('draft');
    });

    it('is blocked by a reference registered by another module (employees, placements)', function () {
        $unit = F::unit('REFU');
        app(OrgReferences::class)->register('unit', fn (int $id, Carbon $on) => $id === $unit->id ? 3 : 0);

        expect(fn () => F::unitDraft(F::hr(), ['name' => 'Refu', 'is_active' => false, 'effective_from' => F::today(1)], $unit))->toThrow(ValidationException::class);
    });

    it('deactivates an unused unit from the effective date and keeps its history; there is no delete route', function () {
        $unit = F::unit('GONE');
        $hr = F::hr();
        F::approve($hr, F::unitDraft($hr, ['name' => 'Gone', 'is_active' => false, 'effective_from' => F::today(2)], $unit));

        $graph = app(OrgGraph::class);
        expect($graph->unitVersionOn($unit->id, BusinessDate::now())->is_active)->toBeTrue()->and($graph->unitVersionOn($unit->id, BusinessDate::now()->addDays(2))->is_active)->toBeFalse()
            ->and($graph->tree(BusinessDate::now()->addDays(2)))->toBe([]);
        expect(OrgUnit::count())->toBe(1);
        $deleteRoutes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'organization') && in_array('DELETE', $r->methods(), true));
        expect($deleteRoutes)->toHaveCount(0);
    });
});

describe('chart', function () {
    it('builds the tree for a date, hiding inactive units, and scopes it for a unit-scoped viewer', function () {
        $group = F::unit('GRP');
        $a = F::unit('CHA', $group->id, ['name' => 'Alpha']);
        $b = F::unit('CHB', $group->id, ['name' => 'Beta']);
        F::unit('CHC', $a->id, ['name' => 'Gamma']);

        $graph = app(OrgGraph::class);
        $tree = $graph->tree(BusinessDate::now());
        expect($tree)->toHaveCount(1)->and($tree[0]['code'])->toBe('GRP')->and(array_column($tree[0]['children'], 'code'))->toBe(['CHA', 'CHB'])->and($tree[0]['children'][0]['children'][0]['code'])->toBe('CHC');

        $scoped = $graph->tree(BusinessDate::now(), [$a->id, ...$graph->descendants($a->id, BusinessDate::now())]);
        expect($scoped)->toHaveCount(1)->and($scoped[0]['code'])->toBe('CHA')->and($scoped[0]['children'][0]['code'])->toBe('CHC');
        expect($graph->tree(BusinessDate::now()->subYear()))->toBe([]); // sebelum struktur ada
        unset($b);
    });
});
