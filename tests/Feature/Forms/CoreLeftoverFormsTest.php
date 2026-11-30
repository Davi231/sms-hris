<?php

use App\Models\User;
use Tests\Support\EmployeeFixtures as E;
use Tests\Support\Forms as F;
use Tests\Support\KpiFixtures as K;
use Tests\Support\ManpowerFixtures as M;

/* Formulir Fase 1 dan 3 yang belum pernah ditekan test mana pun. */

it('links an employee account from the employee page', function () {
    E::boot();
    $employee = E::draft();
    $account = User::factory()->create(['email' => 'akun.baru@contoh.test']);
    $this->actingAs(E::hr()->fresh());
    $page = route('emp.show', ['employee' => $employee->id, 'tab' => 'employment'], false);

    foreach (['profile', 'employment', 'account', 'documents'] as $tab) {
        $page = route('emp.show', ['employee' => $employee->id, 'tab' => $tab], false);

        if (str_contains($this->get($page)->getContent(), "/people/employees/{$employee->id}/account")) {
            break;
        }
    }

    F::ok($this, $page, "/people/employees/{$employee->id}/account", ['email' => $account->email]);
    expect($employee->fresh()->user_id)->toBe($account->id);
});

it('cancels a manpower request from its page', function () {
    M::boot();
    $creator = M::submitter()->fresh();
    $request = M::draft(M::slot(), actor: $creator);
    $page = route('man.show', $request, false);
    $this->actingAs($creator);
    F::ok($this, $page, "{$page}/cancel", ['reason' => 'Tidak jadi dibutuhkan']);

    expect($request->fresh()->getAttribute('status'))->toBe('cancelled');
});

it('edits a KPI draft, removes an indicator, and discards the draft', function () {
    K::boot();
    $admin = K::admin()->fresh();
    $template = K::draftTemplate([[], ['name' => 'Indikator kedua']], $admin);
    $page = route('kpi.templates.show', $template, false);
    $base = "/kpi/templates/{$template->id}";
    $this->actingAs($admin);
    F::ok($this, $page, "{$base}/draft/update", ['name' => 'Nama baru']);
    $indicator = $template->versions()->latest('id')->first()->indicators()->latest('id')->first();
    F::ok($this, $page, "{$base}/indicators/{$indicator->id}/remove");
    expect($indicator->fresh())->toBeNull();

    // Draf baru dari template yang sudah aktif dapat dibuang.
    $active = K::template();
    $page = route('kpi.templates.show', $active, false);
    $base = "/kpi/templates/{$active->id}";
    $versions = $active->versions()->count();
    $this->actingAs($admin);
    F::ok($this, $page, "{$base}/draft");
    expect($active->versions()->count())->toBe($versions + 1);
    F::ok($this, $page, "{$base}/draft/discard", ['reason' => 'Salah susun']);
    expect($active->versions()->where('status', 'draft')->count())->toBe(0);
});
