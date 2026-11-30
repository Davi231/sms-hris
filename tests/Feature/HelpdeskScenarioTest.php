<?php

use App\Models\User;
use App\Modules\Helpdesk\TicketEscalation;
use App\Modules\Rbac\Database\Seeders\RbacSeeder;
use Illuminate\Support\Carbon;
use Tests\Support\HelpdeskFixtures as H;
use Tests\Support\Rbac;

/*
| E2E-06, UX-10: tiket gaji dan tiket rahasia masuk antrean berbeda; balasan, eskalasi SLA, resolve, reopen lewat HTTP; petugas tanpa
| izin antrean tidak melihat isi. Jam SLA di sini hanya contoh (DEC-07).
*/

beforeEach(function () {
    H::boot();
    $this->seed(RbacSeeder::class);
    H::category('PAYROLL')->update(['first_response_hours' => 2, 'resolve_hours' => 8]);

    $this->role = function (string $key): User {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::seeded($key), [['company']]);

        return $user;
    };
});

afterEach(fn () => Carbon::setTestNow());

it('routes salary and confidential tickets to different queues and runs the whole cycle', function () {
    $worker = H::employee();
    $payroll = ($this->role)('payroll_staff');
    $general = ($this->role)('helpdesk_staff');
    $special = H::confidential();
    $salary = H::ticket($worker['user'], 'PAYROLL', 'Selisih gaji');
    $secret = H::ticket($worker['user'], 'CONFIDENTIAL', 'Laporan perundungan');

    expect([$salary->queue, $secret->queue])->toBe(['payroll', 'confidential']);

    $this->actingAs($general)->get('/helpdesk')->assertOk()->assertDontSee($salary->number)->assertDontSee($secret->number);
    $this->get("/helpdesk/{$salary->id}")->assertNotFound();
    $this->get("/helpdesk/{$secret->id}")->assertNotFound();
    $this->get('/helpdesk?search=perundungan')->assertDontSee($secret->number);
    expect($this->get('/helpdesk/export')->assertOk()->streamedContent())->not->toContain($secret->number);

    $this->actingAs($payroll)->get('/helpdesk')->assertSee($salary->number)->assertDontSee($secret->number);
    $this->get("/helpdesk/{$secret->id}")->assertNotFound();
    $this->actingAs($special)->get('/helpdesk')->assertSee($secret->number)->assertDontSee($salary->number);

    Carbon::setTestNow(now()->addHours(3)); // respons pertama terlambat
    expect(app(TicketEscalation::class)->run())->toBe(1)->and($salary->fresh()->escalated_at)->not->toBeNull()->and($salary->fresh()->status)->toBe('open');

    $this->actingAs($payroll)->post("/helpdesk/{$salary->id}/reply", ['message' => 'Sedang dicek', 'key' => 'r1'])->assertRedirect();
    $this->post("/helpdesk/{$salary->id}/resolve", ['reason' => 'Dikoreksi periode depan', 'key' => 'r2'])->assertRedirect();
    $this->actingAs($worker['user'])->get("/employee/helpdesk/{$salary->id}")->assertOk()->assertSee('Dikoreksi periode depan');
    $this->post("/employee/helpdesk/{$salary->id}/reopen", ['reason' => 'Masih selisih', 'key' => 'r3'])->assertRedirect();
    expect($salary->fresh()->status)->toBe('reopened');
    $this->actingAs($payroll)->post("/helpdesk/{$salary->id}/resolve", ['reason' => 'Sudah dijelaskan', 'key' => 'r4'])->assertRedirect();
    $this->actingAs($worker['user'])->post("/employee/helpdesk/{$salary->id}/close", ['key' => 'r5'])->assertRedirect();

    expect($salary->fresh()->status)->toBe('closed');
});
