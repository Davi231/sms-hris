<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Organization\Actions\SubmitOrgChange;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\OrgGraph;
use App\Modules\Organization\OrgScope;
use App\Modules\Organization\OrgSubordinateResolver;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\SimulatedResource;
use App\Support\Scope\SubordinateResolver;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrgFixtures as F;
use Tests\Support\Rbac;

/*
| ORG-003 atasan: cegah siklus hierarki (UAT-ORG), tanggal efektif, approval; resolver bawahan untuk scope `subordinates`.
*/

beforeEach(fn () => F::boot());

function people(int $n): array
{
    return array_map(fn () => User::factory()->create(), range(1, $n));
}

describe('supervisor changes', function () {
    it('sets a supervisor from the effective date through approval, keeping earlier history', function () {
        [$a, $b, $c] = people(3);
        F::supervise($a->id, $b->id, F::today());
        F::supervise($a->id, $c->id, F::today(5));

        $graph = app(OrgGraph::class);
        expect($graph->supervisorOn($a->id, BusinessDate::now()))->toBe($b->id)->and($graph->supervisorOn($a->id, BusinessDate::now()->addDays(4)))->toBe($b->id)->and($graph->supervisorOn($a->id, BusinessDate::now()->addDays(5)))->toBe($c->id)
            ->and($graph->supervisorOn($a->id, BusinessDate::now()->subDay()))->toBeNull()->and(OrgSupervisorLink::count())->toBe(2);
    });

    it('allows removing the supervisor from a date (null supervisor)', function () {
        [$a, $b] = people(2);
        F::supervise($a->id, $b->id, F::today());
        F::supervise($a->id, null, F::today(3));

        expect(app(OrgGraph::class)->supervisorOn($a->id, BusinessDate::now()->addDays(3)))->toBeNull();
    });

    it('is a draft with no effect until approved, and the maker cannot approve it', function () {
        [$a, $b] = people(2);
        $both = F::user(['ORG.view', 'ORG.update', 'ORG.submit', 'ORG.approve']);
        $draft = F::supervisorDraft($both, $a->id, $b->id);

        expect($draft->status)->toBe('draft')->and(app(OrgGraph::class)->supervisorOn($a->id, BusinessDate::now()))->toBeNull();
        $request = app(SubmitOrgChange::class)->handle($both, $draft, 's1');
        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class);
    });

    it('rejects a self-supervisor, inactive accounts, past dates and same-date conflicts', function () {
        [$a, $b, $c] = people(3);
        $inactive = User::factory()->create();
        $inactive->forceFill(['status' => 'inactive'])->save();
        $hr = F::hr();

        expect(fn () => F::supervisorDraft($hr, $a->id, $a->id))->toThrow(ValidationException::class)
            ->and(fn () => F::supervisorDraft($hr, $a->id, $inactive->id))->toThrow(ValidationException::class)
            ->and(fn () => F::supervisorDraft($hr, $inactive->id, $a->id))->toThrow(ValidationException::class)
            ->and(fn () => F::supervisorDraft($hr, $a->id, $b->id, '2020-01-01'))->toThrow(ValidationException::class);

        F::supervise($a->id, $b->id, F::today(2));
        expect(fn () => F::supervisorDraft($hr, $a->id, $c->id, F::today(2)))->toThrow(ValidationException::class);
    });

    it('needs ORG.update and refuses a change while the previous one awaits approval', function () {
        [$a, $b, $c] = people(3);

        expect(fn () => F::supervisorDraft(F::user(['ORG.view']), $a->id, $b->id))->toThrow(AuthorizationException::class);

        $hr = F::hr();
        $draft = F::supervisorDraft($hr, $a->id, $b->id, F::today(2));
        app(SubmitOrgChange::class)->handle($hr, $draft, 's1');
        expect(fn () => F::supervisorDraft($hr, $a->id, $c->id, F::today(3)))->toThrow(ValidationException::class);
    });
});

describe('hierarchy cycle (UAT-ORG)', function () {
    it('UAT: A is B\'s supervisor, then B as A\'s supervisor is rejected', function () {
        [$a, $b] = people(2);
        F::supervise($b->id, $a->id); // A atasan B

        expect(fn () => F::supervisorDraft(F::hr(), $a->id, $b->id))->toThrow(ValidationException::class); // B atasan A
        expect(OrgSupervisorLink::where('subject_user_id', $a->id)->count())->toBe(0);
    });

    it('rejects an indirect cycle A > B > C > A', function () {
        [$a, $b, $c] = people(3);
        F::supervise($b->id, $a->id); // A atasan B
        F::supervise($c->id, $b->id); // B atasan C

        expect(fn () => F::supervisorDraft(F::hr(), $a->id, $c->id))->toThrow(ValidationException::class); // C atasan A
    });

    it('rejects a cycle that only appears on a future effective date', function () {
        [$a, $b, $c] = people(3);
        F::supervise($b->id, $a->id, F::today(10)); // mulai hari ke-10: A atasan B
        F::supervise($c->id, $b->id, F::today(10)); // B atasan C

        // C atasan A mulai hari ke-5 → hari ke-10 menjadi siklus
        expect(fn () => F::supervisorDraft(F::hr(), $a->id, $c->id, F::today(5)))->toThrow(ValidationException::class);
        // mulai setelah A tidak lagi berada di bawah rantai itu tetap ditolak karena rantai tetap berlaku
        expect(fn () => F::supervisorDraft(F::hr(), $a->id, $c->id, F::today(20)))->toThrow(ValidationException::class);
    });

    it('allows a change that is not a cycle once the old link has been replaced', function () {
        [$a, $b, $c] = people(3);
        F::supervise($b->id, $a->id, F::today());
        F::supervise($b->id, $c->id, F::today(3)); // B pindah ke bawah C mulai hari ke-3

        expect(F::supervisorDraft(F::hr(), $a->id, $b->id, F::today(4))->status)->toBe('draft'); // setelah B pindah, A boleh di bawah B
    });

    it('counts pending (in review) links at submit, and re-checks at approval', function () {
        [$a, $b] = people(2);
        $hr = F::hr();
        $manager = F::manager();
        $aUnderB = F::supervisorDraft($hr, $a->id, $b->id, F::today(2));
        $bUnderA = F::supervisorDraft($hr, $b->id, $a->id, F::today(2)); // draf: lolos pemeriksaan simpan
        $r1 = app(SubmitOrgChange::class)->handle($hr, $aUnderB, 's1');

        expect(fn () => app(SubmitOrgChange::class)->handle($hr, $bUnderA, 's2'))->toThrow(ValidationException::class);

        $r2 = app(ApprovalEngine::class)->submit($bUnderA->fresh(), 'org.supervisor', $hr, 'B > A', 'raw-1'); // jalan pintas
        app(ApprovalEngine::class)->decide($r1, $manager, 'approve', null, 'd1');

        expect(fn () => app(ApprovalEngine::class)->decide($r2, $manager, 'approve', null, 'd2'))->toThrow(ValidationException::class);
        expect($bUnderA->fresh()->status)->toBe('in_review')->and($aUnderB->fresh()->status)->toBe('active');
    });

    it('limits the chain depth to the configured maximum', function () {
        SystemParameter::create(['key' => 'org.max_depth', 'value' => 2, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        [$a, $b, $c, $d] = people(4);
        F::supervise($b->id, $a->id);
        F::supervise($c->id, $b->id);

        expect(fn () => F::supervisorDraft(F::hr(), $d->id, $c->id))->toThrow(ValidationException::class);
    });
});

describe('subordinate resolver and scope', function () {
    it('answers subordinate by the chain in force on the date (transitive by default)', function () {
        [$boss, $mid, $staff, $other] = people(4);
        F::supervise($mid->id, $boss->id, F::today());
        F::supervise($staff->id, $mid->id, F::today());
        F::supervise($other->id, $boss->id, F::today(5));
        $resolver = app(Container::class)->make(SubordinateResolver::class);

        expect($resolver)->toBeInstanceOf(OrgSubordinateResolver::class)
            ->and($resolver->isSubordinate($boss, $mid->id, BusinessDate::now()))->toBeTrue()
            ->and($resolver->isSubordinate($boss, $staff->id, BusinessDate::now()))->toBeTrue()
            ->and($resolver->isSubordinate($mid, $boss->id, BusinessDate::now()))->toBeFalse()
            ->and($resolver->isSubordinate($staff, $mid->id, BusinessDate::now()))->toBeFalse()
            ->and($resolver->isSubordinate($boss, $other->id, BusinessDate::now()))->toBeFalse()
            ->and($resolver->isSubordinate($boss, $other->id, BusinessDate::now()->addDays(5)))->toBeTrue();
    });

    it('only counts direct reports when the transitive parameter is off', function () {
        SystemParameter::create(['key' => 'org.subordinates_transitive', 'value' => false, 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        [$boss, $mid, $staff] = people(3);
        F::supervise($mid->id, $boss->id);
        F::supervise($staff->id, $mid->id);
        $resolver = app(SubordinateResolver::class);

        expect($resolver->isSubordinate($boss, $mid->id, BusinessDate::now()))->toBeTrue()->and($resolver->isSubordinate($boss, $staff->id, BusinessDate::now()))->toBeFalse();
    });

    it('makes the `subordinates` scope work in the access evaluator, only for people below the user', function () {
        [$boss, $staff, $stranger] = people(3);
        F::supervise($staff->id, $boss->id);
        Rbac::grant($boss, Rbac::role('sub-role', ['EMP.view']), [['subordinates']]);
        $evaluator = app(AccessEvaluator::class);

        expect($evaluator->simulate($boss, 'EMP.view', new SimulatedResource(['subject_user_id' => $staff->id]))->allowed)->toBeTrue()
            ->and($evaluator->simulate($boss, 'EMP.view', new SimulatedResource(['subject_user_id' => $stranger->id]))->allowed)->toBeFalse()
            ->and($evaluator->simulate($staff, 'EMP.view', new SimulatedResource(['subject_user_id' => $boss->id]))->allowed)->toBeFalse();
    });
});

describe('visible units', function () {
    it('gives company scope everything and unit scope the unit plus its descendants only', function () {
        $a = F::unit('VA');
        $child = F::unit('VAC', $a->id);
        $b = F::unit('VB');

        $company = F::hr();
        $scoped = F::hr([['unit', $a->id]]);
        $scope = app(OrgScope::class);

        expect($scope->visibleUnitIds($company, BusinessDate::now()))->toBeNull()->and($scope->visibleUnitIds($scoped, BusinessDate::now()))->toEqualCanonicalizing([$a->id, $child->id])
            ->and($scope->visibleUnitIds(F::user(['ORG.view'], [['site', 3]]), BusinessDate::now()))->toBe([]);
        unset($b);
    });
});
