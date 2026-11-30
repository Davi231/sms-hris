<?php

use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\ApprovalEngine;
use App\Support\Time\BusinessDate;
use Tests\Support\ApprovalFixtures as F;
use Tests\Support\NegativeAccess;

/*
| Akses negatif APR (template NegativeAccess):
|  ROLE : workflow, aktivasi, delegasi tanpa permission ditolak (403); pemohon tidak bisa memutuskan transaksinya;
|  SCOPE: pengajuan di luar scope / milik orang lain = 404; delegasi orang lain = 404;
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; keputusan tidak mengubah status.
*/

beforeEach(function () {
    F::boot();
    app(PermissionCatalog::class)->sync();
    Permission::firstOrCreate(['key' => 'TST.approve'], ['module' => 'TST', 'action' => 'approve']);
});

it('refuses on role, scope and direct URL', function () {
    F::workflow([[1, 'Persetujuan', 'TST.approve']]);
    $creator = F::user(['TST.approve']);
    $request = app(ApprovalEngine::class)->submit(F::subject($creator, ['site_id' => 9]), F::TYPE, $creator, 'Uji', 'sub-1');
    $draft = ApprovalWorkflow::create(['transaction_type' => F::TYPE, 'name' => 'Draf', 'scope_key' => 'company', 'version' => 5, 'status' => 'draft', 'created_by' => 1, 'last_edited_by' => 1]);
    $delegator = F::user(['APR.delegate']);
    $delegation = ApprovalDelegation::create(['delegator_id' => $delegator->id, 'delegate_id' => F::user()->id, 'transaction_types' => [F::TYPE], 'effective_from' => BusinessDate::today(), 'effective_to' => BusinessDate::now()->addDay()->toDateString()]);
    $nobody = F::user();
    $otherSite = F::user(['TST.approve', 'APR.history'], [['site', 4]]);
    $unchanged = fn () => expect($request->fresh()->status)->toBe('in_review')->and(ApprovalDecision::count())->toBe(0)->and($draft->fresh()->status)->toBe('draft')->and($delegation->fresh()->status)->toBe('active');
    $decide = ['decision' => 'approve', 'key' => 'k', 'version' => 1];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings/approvals/workflows', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings/approvals/workflows/new', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/settings/approvals/workflows/{$draft->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/approvals/workflows/{$draft->id}/activate", fn () => F::user(['APR.configure']), 403, ['key' => 'a'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/approvals/delegations', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/approvals/delegations', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/approvals/{$request->public_id}", fn () => $nobody, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/approvals/{$request->public_id}", fn () => $otherSite, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/approvals/{$request->public_id}/decide", fn () => $otherSite, 404, $decide, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/approvals/{$request->public_id}/cancel", fn () => $nobody, 404, ['reason' => 'x', 'key' => 'c'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/approvals/delegations/{$delegation->id}/revoke", fn () => F::user(['APR.delegate']), 404, ['key' => 'r'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/approvals/{$request->public_id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/approvals/{$request->public_id}/decide", null, 302, $decide, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/settings/approvals/workflows/{$draft->id}/activate", null, 302, ['key' => 'a'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/approvals', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('lets the requester see but not decide their own request (denied, request unchanged)', function () {
    F::workflow([[1, 'Persetujuan', 'TST.approve']]);
    $creator = F::user(['TST.approve']);
    $request = app(ApprovalEngine::class)->submit(F::subject($creator), F::TYPE, $creator, 'Uji', 'sub-2');

    $this->actingAs($creator)->get(route('approvals.show', $request->public_id))->assertOk();
    $this->actingAs($creator)->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'k', 'version' => $request->lock_version])->assertSessionHas('feedback.type', 'error');

    expect(ApprovalRequest::find($request->id)->status)->toBe('in_review');
});
