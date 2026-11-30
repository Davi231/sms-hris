<?php

use App\Models\User;
use App\Modules\Approval\Livewire\WorkflowEditor;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;
use Livewire\Livewire;
use Tests\Support\ApprovalFixtures as F;

/*
| UI APR: /approvals (tugas, pengajuan saya, histori), detail + keputusan, delegasi, daftar/editor/aktivasi workflow.
| Otorisasi per objek: orang asing = 404; keputusan diperiksa ulang engine.
*/

beforeEach(function () {
    F::boot();
    app(PermissionCatalog::class)->sync();
    Permission::firstOrCreate(['key' => 'TST.approve'], ['module' => 'TST', 'action' => 'approve']);
});

function submitted(?User $creator = null, array $attributes = [], string $label = 'Pengajuan uji'): ApprovalRequest
{
    $creator ??= F::user();

    return app(ApprovalEngine::class)->submit(F::subject($creator, $attributes), F::TYPE, $creator, $label, 'sub-'.uniqid());
}

function decisionPayload(ApprovalRequest $r, string $decision, array $extra = []): array
{
    return ['decision' => $decision, 'key' => 'k-'.uniqid(), 'version' => $r->lock_version] + $extra;
}

describe('lists', function () {
    it('shows my tasks, my requests and (only with APR.history) the history', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $approver = F::user(['TST.approve']);
        $request = submitted($creator, label: 'Permintaan A');

        $this->actingAs($approver)->get(route('approvals.index'))->assertOk()->assertSee('Permintaan A')->assertSee(__('apr::apr.ui.via_direct'));
        $this->actingAs($creator)->get(route('approvals.index'))->assertOk()->assertSee(__('apr::apr.ui.empty_tasks_title'))->assertDontSee('Permintaan A');
        $this->actingAs($creator)->get(route('approvals.index', ['tab' => 'mine']))->assertOk()->assertSee('Permintaan A');
        $this->actingAs($creator)->get(route('approvals.index', ['tab' => 'history']))->assertOk()->assertDontSee('Permintaan A'); // tanpa APR.history jatuh ke tugas

        $auditor = F::user(['APR.history']);
        $this->actingAs($auditor)->get(route('approvals.index', ['tab' => 'history']))->assertOk()->assertSee('Permintaan A');
    });

    it('limits history to the scope of APR.history', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        submitted(attributes: ['site_id' => 9], label: 'Site sembilan');
        submitted(attributes: ['site_id' => 4], label: 'Site empat');

        $this->actingAs(F::user(['APR.history'], [['site', 9]]))->get(route('approvals.index', ['tab' => 'history']))->assertSee('Site sembilan')->assertDontSee('Site empat');
    });
});

describe('detail', function () {
    it('is visible to the requester, task holders, participants and scoped history readers; 404 for others', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $approver = F::user(['TST.approve']);
        $request = submitted($creator, ['site_id' => 9]);

        foreach ([$creator, $approver, F::user(['APR.history'], [['site', 9]])] as $user) {
            $this->actingAs($user)->get(route('approvals.show', $request->public_id))->assertOk()->assertSee(__('apr::apr.ui.snapshot'));
        }

        foreach ([F::user(), F::user(['TST.approve'], [['site', 4]]), F::user(['APR.history'], [['site', 4]])] as $stranger) {
            $this->actingAs($stranger)->get(route('approvals.show', $request->public_id))->assertNotFound();
        }

        app(ApprovalEngine::class)->decide($request, $approver, 'approve', null, 'k1');
        $this->actingAs($approver)->get(route('approvals.show', $request->public_id))->assertOk()->assertSee(__('apr::apr.decision.approve')); // peserta tetap melihat
    });

    it('offers decisions only to someone holding a task, and cancel to the requester', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $approver = F::user(['TST.approve']);
        $request = submitted($creator);

        $this->actingAs($approver)->get(route('approvals.show', $request->public_id))->assertSee(__('apr::apr.ui.approve'))->assertDontSee(__('apr::apr.ui.cancel'));
        $this->actingAs($creator)->get(route('approvals.show', $request->public_id))->assertDontSee(__('apr::apr.ui.approve'))->assertSee(__('apr::apr.ui.cancel'));
    });
});

describe('decisions', function () {
    it('approves through the page, shows the transaction ID, and a repeated submit has one effect', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        $request = submitted();
        $payload = decisionPayload($request, 'approve');

        $this->actingAs($approver)->post(route('approvals.decide', $request->public_id), $payload)->assertRedirect(route('approvals.show', $request->public_id))
            ->assertSessionHas('feedback.type', 'success');
        $this->actingAs($approver)->post(route('approvals.decide', $request->public_id), $payload)->assertSessionHas('feedback.type', 'info');

        expect($request->fresh()->status)->toBe('approved')->and(ApprovalDecision::where('request_id', $request->id)->count())->toBe(1);
    });

    it('requires a reason to reject or return, and keeps the request open', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $approver = F::user(['TST.approve']);
        $request = submitted();

        $this->actingAs($approver)->post(route('approvals.decide', $request->public_id), decisionPayload($request, 'reject'))->assertSessionHasErrors('reason');
        expect($request->fresh()->status)->toBe('in_review');

        $this->actingAs($approver)->post(route('approvals.decide', $request->public_id), decisionPayload($request, 'return', ['reason' => 'Lengkapi lampiran']))->assertSessionHas('feedback.type', 'success');
        expect($request->fresh()->status)->toBe('returned');
    });

    it('reports a conflict when the page was opened on an older version', function () {
        F::workflow([[1, 'Reviu', 'TST.approve', 'APR.fallback', 1], [1, 'Persetujuan', 'TST.approve', 'APR.fallback', 2]]);
        $a = F::user(['TST.approve']);
        $b = F::user(['TST.approve']);
        $request = submitted();
        $stale = decisionPayload($request, 'approve');

        $this->actingAs($a)->post(route('approvals.decide', $request->public_id), decisionPayload($request, 'approve'));
        $this->actingAs($b)->post(route('approvals.decide', $request->public_id), $stale)->assertSessionHasErrors('request');

        expect(ApprovalDecision::where('request_id', $request->id)->count())->toBe(1)->and($request->fresh()->status)->toBe('in_review');
    });

    it('denies the requester (no self-approval) with a reference ID and changes nothing', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user(['TST.approve']);
        $request = submitted($creator);

        $this->actingAs($creator)->post(route('approvals.decide', $request->public_id), decisionPayload($request, 'approve'))->assertSessionHas('feedback.type', 'error');
        expect($request->fresh()->status)->toBe('in_review')->and(ApprovalDecision::count())->toBe(0);
    });

    it('cancels by the requester with a reason; a stranger gets 404', function () {
        F::workflow([[1, 'Persetujuan', 'TST.approve']]);
        $creator = F::user();
        $request = submitted($creator);

        $this->actingAs(F::user())->post(route('approvals.cancel', $request->public_id), ['reason' => 'x', 'key' => 'c1'])->assertNotFound();
        $this->actingAs($creator)->post(route('approvals.cancel', $request->public_id), ['key' => 'c2'])->assertSessionHasErrors('reason');
        $this->actingAs($creator)->post(route('approvals.cancel', $request->public_id), ['reason' => 'salah input', 'key' => 'c3'])->assertSessionHas('feedback.type', 'success');

        expect($request->fresh()->status)->toBe('cancelled');
    });
});

describe('delegations', function () {
    it('creates and revokes my own delegation; others cannot revoke it', function () {
        $delegator = F::user(['APR.delegate']);
        $delegate = F::user(['TST.approve']);

        $this->actingAs($delegator)->post(route('approvals.delegations.store'), [
            'delegate_email' => $delegate->email, 'transaction_types' => [F::TYPE], 'effective_from' => BusinessDate::today(), 'effective_to' => BusinessDate::now()->addWeek()->toDateString(), 'key' => 'd1',
        ])->assertSessionHas('feedback.type', 'success');

        $delegation = ApprovalDelegation::sole();
        $this->actingAs($delegator)->get(route('approvals.delegations'))->assertOk()->assertSee($delegate->name);
        $this->actingAs(F::user(['APR.delegate']))->post(route('approvals.delegations.revoke', $delegation), ['key' => 'r0'])->assertNotFound();
        $this->actingAs($delegator)->post(route('approvals.delegations.revoke', $delegation), ['key' => 'r1'])->assertSessionHas('feedback.type', 'success');

        expect($delegation->fresh()->status)->toBe('revoked');
    });

    it('reports an unknown delegate inline', function () {
        $this->actingAs(F::user(['APR.delegate']))->post(route('approvals.delegations.store'), [
            'delegate_email' => 'tidak-ada@example.test', 'transaction_types' => [F::TYPE], 'effective_from' => BusinessDate::today(), 'effective_to' => BusinessDate::now()->addDay()->toDateString(), 'key' => 'd2',
        ])->assertSessionHasErrors('delegate_email');
        expect(ApprovalDelegation::count())->toBe(0);
    });
});

describe('workflows', function () {
    it('lists versions and lets the configurer create a draft that someone else activates', function () {
        $maker = F::user(['APR.configure']);
        $publisher = F::user(['APR.publish']);

        $this->actingAs($maker);
        Livewire::test(WorkflowEditor::class)
            ->set('transactionType', F::TYPE)->set('name', 'Alur baru')
            ->set('steps', [['position' => 1, 'name' => 'Persetujuan', 'permission' => 'TST.approve', 'fallback_permission' => 'APR.fallback']])
            ->call('save')->assertHasNoErrors()->assertRedirect(route('approvals.workflows'));

        $workflow = ApprovalWorkflow::sole();
        expect($workflow->status)->toBe('draft');
        $this->actingAs($maker)->get(route('approvals.workflows'))->assertOk()->assertSee('Alur baru')->assertDontSee(__('apr::apr.ui.activate_title'));

        $this->actingAs($maker)->post(route('approvals.workflows.activate', $workflow), ['key' => 'a0'])->assertForbidden(); // tidak punya APR.publish
        $this->actingAs($publisher)->get(route('approvals.workflows'))->assertOk()->assertSee('Alur baru');
        $this->actingAs($publisher)->post(route('approvals.workflows.activate', $workflow), ['key' => 'a1'])->assertSessionHas('feedback.type', 'success');

        expect($workflow->fresh()->status)->toBe('active');
    });

    it('blocks self-activation (maker-checker) even for someone holding both permissions', function () {
        $both = F::user(['APR.configure', 'APR.publish']);
        $this->actingAs($both);
        Livewire::test(WorkflowEditor::class)->set('transactionType', F::TYPE)->set('name', 'Alur sendiri')
            ->set('steps', [['position' => 1, 'name' => 'Persetujuan', 'permission' => 'TST.approve', 'fallback_permission' => 'APR.fallback']])->call('save');

        $workflow = ApprovalWorkflow::sole();
        $this->actingAs($both)->post(route('approvals.workflows.activate', $workflow), ['key' => 'a2'])->assertSessionHas('feedback.type', 'error');

        expect($workflow->fresh()->status)->toBe('draft');
    });

    it('shows validation errors for an incomplete draft and does not save it', function () {
        $this->actingAs(F::user(['APR.configure']));
        Livewire::test(WorkflowEditor::class)->set('transactionType', F::TYPE)->set('name', 'Tanpa izin')
            ->set('steps', [['position' => 1, 'name' => 'Tahap', 'permission' => 'XXX.unknown', 'fallback_permission' => 'APR.fallback']])->call('save')->assertHasErrors('steps');

        expect(ApprovalWorkflow::count())->toBe(0);
    });

    it('edits only drafts; an active version is 404', function () {
        $maker = F::user(['APR.configure']);
        $active = F::workflow([[1, 'Persetujuan', 'TST.approve']]);

        $this->actingAs($maker)->get(route('approvals.workflows.edit', $active))->assertNotFound();
    });
});
