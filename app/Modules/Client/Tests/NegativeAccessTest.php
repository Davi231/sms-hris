<?php

use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientContact;
use Tests\Support\ClientFixtures as F;
use Tests\Support\NegativeAccess;
use Tests\Support\OrgFixtures as O;

/*
| Akses negatif CLI (template NegativeAccess):
|  ROLE : tanpa CLI.view/manage ditolak (403); penyetuju tanpa CLI.manage tidak bisa mengubah;
|  SCOPE: klien di luar scope proyek = 404 (detail, ubah, kontak, status, override);
|  URL  : URL/POST langsung tanpa sesi diarahkan ke login; tidak ada perubahan data; tidak ada rute DELETE.
*/

beforeEach(fn () => F::boot());

it('refuses on role, scope and direct URL', function () {
    $ops = F::ops();
    $mine = F::active($ops, ['code' => 'MINE', 'name' => 'PT Saya']);
    $other = F::active($ops, ['code' => 'OTHER', 'name' => 'PT Lain']);
    app(ClientIntegrations::class)->registerScope(
        fn (int $id) => ['project' => [$id === $mine->id ? 7 : 8]],
        fn (string $type, int $ref) => $type === 'project' ? ($ref === 7 ? [$mine->id] : ($ref === 8 ? [$other->id] : [])) : [],
    );
    $nobody = O::user([]);
    $viewer = O::user(['CLI.view']);
    $reviewer = F::reviewer();
    $scoped = F::ops([['project', 7]]);
    $pic = $other->primaryContact();
    $unchanged = fn () => expect($other->fresh()->status)->toBe('active')->and($other->fresh()->name)->toBe('PT Lain')->and(Client::count())->toBe(2)->and(ClientContact::count())->toBe(2);
    $form = ['name' => 'Diubah', 'key' => 'n1'];
    $contact = ['name' => 'Baru', 'phone' => '0215550000', 'key' => 'n2'];

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/clients', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', "/clients/{$other->id}", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', '/clients', fn () => $viewer, 403, ['code' => 'NOPE', 'name' => 'x', 'key' => 'n3'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}", fn () => $viewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}", fn () => $reviewer, 403, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}/contacts", fn () => $viewer, 403, $contact, $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}/deactivate", fn () => $viewer, 403, ['reason' => 'x', 'key' => 'n4'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}/override", fn () => $reviewer, 403, ['reason' => 'x', 'key' => 'n5'], $unchanged),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/clients/{$other->id}/activate", fn () => $viewer, 403, ['key' => 'n6'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/clients/{$other->id}", fn () => $scoped, 404),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/clients/{$other->id}", fn () => $scoped, 404, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/clients/{$other->id}/contacts", fn () => $scoped, 404, $contact, $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/clients/{$other->id}/contacts/{$pic->id}", fn () => $scoped, 404, $contact + ['is_primary' => '1'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/clients/{$other->id}/deactivate", fn () => $scoped, 404, ['reason' => 'x', 'key' => 'n7'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/clients/{$other->id}/override", fn () => $scoped, 404, ['reason' => 'x', 'key' => 'n8'], $unchanged),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', '/clients/99999', fn () => $viewer, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/clients', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'GET', "/clients/{$other->id}", null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/clients/{$other->id}/deactivate", null, 302, ['reason' => 'x', 'key' => 'n9'], $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', "/clients/{$other->id}", null, 302, $form, $unchanged),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/clients', null, 302, ['code' => 'NOPE', 'key' => 'n10'], $unchanged),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

it('has no DELETE route for clients', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'clients') && in_array('DELETE', $r->methods(), true));

    expect($routes)->toHaveCount(0);
});
