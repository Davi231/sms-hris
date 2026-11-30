<?php

use App\Models\User;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use Tests\Support\FakeApprovable;

/*
| GUARD 3 — ApprovalEngine::approve() oleh pembuat transaksi ditolak dan status
| tidak berubah (PRD aturan 4, L.1 langkah 4).
|
| PERLU DIPERLUAS: modul APR menambah transisi status, scope approver, snapshot
| workflow, dan penguncian baris. Tambahkan di sini: status benar-benar berubah
| untuk approver lain, dua approver bersamaan menghasilkan satu keputusan.
*/

it('rejects approval by the creator and leaves the status unchanged', function () {
    $creator = User::factory()->create();
    $item = new FakeApprovable(creatorId: $creator->id, status: 'submitted');

    expect(fn () => app(ApprovalEngine::class)->approve($item, $creator))
        ->toThrow(SelfApprovalException::class);

    expect($item->status())->toBe('submitted');
});

it('rejects self approval regardless of the status', function (string $status) {
    $creator = User::factory()->create();
    $item = new FakeApprovable($creator->id, $status);

    expect(fn () => app(ApprovalEngine::class)->approve($item, $creator))
        ->toThrow(SelfApprovalException::class);
})->with(['draft', 'submitted', 'in_review', 'returned']);

it('lets another user pass the self-approval check', function () {
    $creator = User::factory()->create();
    $approver = User::factory()->create();
    $item = new FakeApprovable($creator->id);

    app(ApprovalEngine::class)->approve($item, $approver);

    expect($item->creatorId())->toBe($creator->id);
});

it('applies the self-approval rule to every access-control object that implements Approvable', function () {
    // PERLU DIPERLUAS: setiap kelas Approvable baru (kontrak, payroll, ...) ditambahkan di sini.
    $creator = User::factory()->create();

    foreach ([
        RoleVersion::make(['created_by' => $creator->id, 'status' => 'draft']),
        RoleAssignment::make(['granted_by' => $creator->id, 'status' => 'pending_approval']),
    ] as $item) {
        expect(fn () => app(ApprovalEngine::class)->approve($item, $creator))->toThrow(SelfApprovalException::class);
    }
});
