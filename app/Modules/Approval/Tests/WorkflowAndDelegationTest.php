<?php

use App\Models\User;
use App\Modules\Approval\Actions\ActivateWorkflow;
use App\Modules\Approval\Actions\CreateDelegation;
use App\Modules\Approval\Actions\RevokeDelegation;
use App\Modules\Approval\Actions\SaveWorkflowDraft;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApprovalFixtures as F;

/*
| APR-001 (workflow berversi: draf -> aktif oleh orang lain, efektif bertanggal, tidak dihapus)
| dan APR-004 (delegasi berbatas jenis transaksi dan periode).
*/

beforeEach(function () {
    F::boot();
    app(PermissionCatalog::class)->sync();
    Permission::firstOrCreate(['key' => 'TST.approve'], ['module' => 'TST', 'action' => 'approve']);
    Permission::firstOrCreate(['key' => 'TST.review'], ['module' => 'TST', 'action' => 'review']);
});

function draftData(array $overrides = []): array
{
    return $overrides + [
        'transaction_type' => F::TYPE, 'name' => 'Alur uji', 'scope' => ['type' => 'company'], 'separation_of_duties' => true,
        'steps' => [['position' => 1, 'name' => 'Reviu', 'permission' => 'TST.review'], ['position' => 2, 'name' => 'Persetujuan', 'permission' => 'TST.approve']],
    ];
}

function configurer(array $permissions = ['APR.configure']): User
{
    return F::user($permissions);
}

describe('workflow definitions', function () {
    it('creates a draft version 1 with ordered steps; nothing takes effect yet', function () {
        $maker = configurer();

        $workflow = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(), 'k1');

        expect($workflow->status)->toBe('draft')->and($workflow->version)->toBe(1)->and($workflow->scope_key)->toBe('company')
            ->and($workflow->steps->pluck('permission', 'position')->all())->toBe([1 => 'TST.review', 2 => 'TST.approve'])
            ->and($workflow->last_edited_by)->toBe($maker->id);
        expect(AuditLog::where('action', 'approval.workflow.saved')->sole()->critical)->toBeTrue();
        $subject = F::subject($maker);
        expect(fn () => app(ApprovalEngine::class)->submit($subject, F::TYPE, $maker, 'x', 'k'))->toThrow(ValidationException::class); // draf tidak berlaku
    });

    it('numbers parallel slots within a position and bumps the version per type and scope', function () {
        $maker = configurer();
        $first = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(['steps' => [
            ['position' => 1, 'name' => 'Hukum', 'permission' => 'TST.review'], ['position' => 1, 'name' => 'Keuangan', 'permission' => 'TST.approve'],
        ]]), 'k1');
        $second = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(['scope' => ['type' => 'site', 'ref' => 9]]), 'k2');
        $third = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(), 'k3');

        expect($first->steps->pluck('slot')->all())->toBe([1, 2])->and($second->scope_key)->toBe('site:9')->and($second->version)->toBe(1)->and($third->version)->toBe(2);
    });

    it('edits only drafts, validates the content, and needs APR.configure', function () {
        $maker = configurer();
        $draft = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(), 'k1');

        $edited = app(SaveWorkflowDraft::class)->handle($maker, $draft, draftData(['name' => 'Diubah']), 'k2');
        expect($edited->id)->toBe($draft->id)->and($edited->name)->toBe('Diubah');
        $draft->update(['status' => 'active']);
        expect(fn () => app(SaveWorkflowDraft::class)->handle($maker, $draft->fresh(), draftData(), 'k3'))->toThrow(ValidationException::class);

        foreach ([
            draftData(['transaction_type' => 'tidak.ada']), draftData(['steps' => []]), draftData(['scope' => ['type' => 'site']]),
            draftData(['steps' => [['position' => 1, 'name' => 'X', 'permission' => 'TST.tidak_ada']]]), draftData(['steps' => [['position' => 0, 'name' => 'X', 'permission' => 'TST.approve']]]),
        ] as $i => $bad) {
            expect(fn () => app(SaveWorkflowDraft::class)->handle($maker, null, $bad, "bad-{$i}"))->toThrow(ValidationException::class);
        }
        expect(fn () => app(SaveWorkflowDraft::class)->handle(F::user(), null, draftData(), 'k9'))->toThrow(AuthorizationException::class);
    });

    it('activates through a different person with APR.publish and retires the previous version', function () {
        $maker = configurer();
        $publisher = F::user(['APR.publish']);
        $old = F::workflow([[1, 'Lama', 'TST.approve']]);
        $draft = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(), 'k1');

        expect(fn () => app(ActivateWorkflow::class)->handle($maker, $draft, null, 'a1'))->toThrow(AuthorizationException::class); // tanpa APR.publish
        $makerPublisher = F::user(['APR.configure', 'APR.publish']);
        $own = app(SaveWorkflowDraft::class)->handle($makerPublisher, null, draftData(['scope' => ['type' => 'site', 'ref' => 1]]), 'k2');
        expect(fn () => app(ActivateWorkflow::class)->handle($makerPublisher, $own, null, 'a2'))->toThrow(SelfApprovalException::class); // maker-checker

        $active = app(ActivateWorkflow::class)->handle($publisher, $draft, null, 'a3');

        expect($active->status)->toBe('active')->and($active->effective_from->toDateString())->toBe(BusinessDate::today())->and($active->activated_by)->toBe($publisher->id);
        expect($old->fresh()->status)->toBe('retired')->and($old->fresh()->effective_to->toDateString())->toBe(BusinessDate::now()->subDay()->toDateString());
        expect(AuditLog::where('action', 'approval.workflow.activated')->sole()->critical)->toBeTrue();
        expect(ApprovalWorkflow::count())->toBeGreaterThanOrEqual(3); // tidak ada yang dihapus
    });

    it('can schedule a future effective date without cutting the current version early', function () {
        $maker = configurer();
        $publisher = F::user(['APR.publish']);
        $current = F::workflow([[1, 'Lama', 'TST.approve']]);
        $draft = app(SaveWorkflowDraft::class)->handle($maker, null, draftData(), 'k1');

        app(ActivateWorkflow::class)->handle($publisher, $draft, BusinessDate::now()->addDays(10)->toDateString(), 'a1');

        expect($current->fresh()->status)->toBe('active')->and($current->fresh()->effective_to->toDateString())->toBe(BusinessDate::now()->addDays(9)->toDateString());
        expect(fn () => app(ActivateWorkflow::class)->handle($publisher, $draft->fresh(), null, 'a2'))->toThrow(ValidationException::class); // sudah aktif
    });
});

describe('delegation', function () {
    function delegate(User $delegator, User $delegate, array $o = []): ?ApprovalDelegation
    {
        return app(CreateDelegation::class)->handle($delegator, $delegate, $o['types'] ?? [F::TYPE], $o['from'] ?? BusinessDate::today(), $o['to'] ?? BusinessDate::now()->addWeek()->toDateString(), 'cuti', $o['key'] ?? 'd-'.uniqid());
    }

    it('creates a bounded delegation for oneself and tells the delegate', function () {
        $delegator = F::user(['APR.delegate']);
        $delegate = F::user();

        $d = delegate($delegator, $delegate);

        expect($d->status)->toBe('active')->and($d->transaction_types)->toBe([F::TYPE])->and($d->delegator_id)->toBe($delegator->id);
        expect(AuditLog::where('action', 'approval.delegation.created')->sole()->critical)->toBeTrue();
        expect(InboxMessage::where('recipient_id', $delegate->id)->where('event_key', 'approval.delegation.granted')->exists())->toBeTrue();
    });

    it('refuses without APR.delegate, to oneself, to an inactive user, with bad types or window', function () {
        $delegator = F::user(['APR.delegate']);
        $delegate = F::user();

        expect(fn () => delegate(F::user(), $delegate))->toThrow(AuthorizationException::class);
        expect(fn () => delegate($delegator, $delegator))->toThrow(ValidationException::class);
        expect(fn () => delegate($delegator, F::user(attributes: ['status' => 'inactive'])))->toThrow(ValidationException::class);
        expect(fn () => delegate($delegator, $delegate, ['types' => []]))->toThrow(ValidationException::class);
        expect(fn () => delegate($delegator, $delegate, ['types' => ['tidak.ada']]))->toThrow(ValidationException::class);
        expect(fn () => delegate($delegator, $delegate, ['from' => BusinessDate::now()->addDays(3)->toDateString(), 'to' => BusinessDate::today()]))->toThrow(ValidationException::class);
        expect(fn () => delegate($delegator, $delegate, ['from' => '2020-01-01', 'to' => '2020-01-31']))->toThrow(ValidationException::class);
    });

    it('is idempotent per key and revocable by the delegator, with effect from then on', function () {
        $delegator = F::user(['APR.delegate']);
        $delegate = F::user();
        $d = delegate($delegator, $delegate, ['key' => 'sama']);

        expect(delegate($delegator, $delegate, ['key' => 'sama']))->toBeNull()->and(ApprovalDelegation::count())->toBe(1);
        expect(fn () => app(RevokeDelegation::class)->handle(F::user(), $d, 'r1'))->toThrow(AuthorizationException::class);

        $revoked = app(RevokeDelegation::class)->handle($delegator, $d, 'r2');

        expect($revoked->status)->toBe('revoked')->and($revoked->revoked_at)->not->toBeNull();
        expect(fn () => app(RevokeDelegation::class)->handle($delegator, $d->fresh(), 'r3'))->toThrow(ValidationException::class);
        expect(AuditLog::where('action', 'approval.delegation.revoked')->sole()->critical)->toBeTrue();
    });
});
