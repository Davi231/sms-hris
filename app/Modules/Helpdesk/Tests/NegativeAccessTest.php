<?php

use App\Modules\Helpdesk\Models\Ticket;
use Illuminate\Http\UploadedFile;
use Tests\Support\HelpdeskFixtures as H;
use Tests\Support\NegativeAccess;

/* Akses negatif HLP: ROLE tanpa izin 403; SCOPE antrean/kategori/pemilik lain 404; URL, lampiran, dan ekspor langsung ditolak (UX-10). */

it('refuses on role, scope and direct URL', function () {
    H::boot();
    $worker = H::employee();
    $other = H::employee();
    $secret = H::ticket($worker['user'], 'CONFIDENTIAL', 'Keluhan sangat rahasia', ['attachment' => UploadedFile::fake()->createWithContent('rahasia.pdf', "%PDF-1.4\n%%EOF")]);
    $plain = H::ticket($worker['user'], 'OTHER', 'Tiket biasa');
    $message = $secret->messages()->sole();
    $nobody = H::agent([]);
    $admin = H::agent();
    $viewer = H::agent(['HLP.view']);
    $elsewhere = H::agent(['HLP.view', 'HLP.resolve'], [['resource', 'category', 999999]]);
    $unchanged = fn () => expect(Ticket::query()->pluck('status')->unique()->all())->toBe(['open']);
    $reason = ['reason' => 'x', 'key' => 'neg-1'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/helpdesk', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/helpdesk/export', fn () => $viewer, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/helpdesk/categories', fn () => $admin, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/helpdesk/{$plain->id}/resolve", fn () => $viewer, 403, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/helpdesk/{$secret->id}", fn () => $admin, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/helpdesk/{$secret->id}/attachments/{$message->id}", fn () => $admin, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/helpdesk/{$secret->id}/resolve", fn () => $admin, 404, $reason, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/helpdesk/{$plain->id}", fn () => $elsewhere, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/helpdesk/{$plain->id}", fn () => $other['user'], 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/employee/helpdesk/{$secret->id}/attachments/{$message->id}", fn () => $other['user'], 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/helpdesk/{$plain->id}", fn () => $other['user'], 403),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/helpdesk/{$secret->id}/attachments/{$message->id}", null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }

    // UX-10: tidak muncul di daftar, pencarian, maupun ekspor petugas umum.
    $this->actingAs($admin)->get('/helpdesk')->assertOk()->assertSee('Tiket biasa')->assertDontSee('Keluhan sangat rahasia');
    $this->get('/helpdesk?search=rahasia')->assertOk()->assertDontSee($secret->number);
    $csv = $this->get('/helpdesk/export')->assertOk()->streamedContent();
    expect($csv)->toContain($plain->number)->not->toContain($secret->number)->not->toContain('Tiket biasa');
    $this->actingAs(H::confidential())->get('/helpdesk')->assertSee('Keluhan sangat rahasia')->assertDontSee('Tiket biasa');
});
