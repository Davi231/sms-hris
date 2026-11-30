<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Client\Actions\ActivateClient;
use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Client\Actions\RequestClosureOverride;
use App\Modules\Client\Actions\SaveClient;
use App\Modules\Client\Actions\SaveClientContact;
use App\Modules\Client\ClientGate;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientStatusChange;
use App\Support\Approval\ApprovalEngine;
use App\Support\Approval\SelfApprovalException;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClientFixtures as F;
use Tests\Support\OrgFixtures as O;

/*
| CLI-001..003: direktori, kontak (PIC), status klien, UAT-CLI (inactive tidak menerima proyek baru, histori tetap), dan penutupan dengan proyek aktif (EX-CLI).
*/

beforeEach(fn () => F::boot());

describe('directory and profile', function () {
    it('creates a draft client with a unique, upper-cased code and writes status history and a critical audit entry', function () {
        $ops = F::ops();

        $client = F::draft($ops, ['code' => 'abc-01', 'name' => 'PT Maju Jaya']);

        expect($client->status)->toBe('draft')->and($client->code)->toBe('ABC-01')->and(ClientStatusChange::where('client_id', $client->id)->sole()->to_status)->toBe('draft')
            ->and(AuditLog::where('action', 'client.created')->sole()->critical)->toBeTrue();
    });

    it('rejects bad or duplicate codes and blank names', function (array $data) {
        F::draft(null, ['code' => 'TAKEN']);

        expect(fn () => F::draft(null, $data))->toThrow(ValidationException::class)->and(Client::count())->toBe(1);
    })->with([
        'too short' => [['code' => 'A']],
        'bad characters' => [['code' => 'ab cd!']],
        'duplicate (case-insensitive)' => [['code' => 'taken']],
        'blank name' => [['code' => 'NEWONE', 'name' => '  ']],
    ]);

    it('updates the name and address but never the code, and refuses an inactive client', function () {
        $ops = F::ops();
        $client = F::active($ops, ['code' => 'KEEP']);

        $updated = app(SaveClient::class)->handle($ops, $client, ['code' => 'GANTI', 'name' => 'Nama Baru', 'address' => 'Alamat Baru'], 'u1');
        expect($updated->code)->toBe('KEEP')->and($updated->name)->toBe('Nama Baru')->and(AuditLog::where('action', 'client.updated')->sole()->metadata['before']['name'])->toBe('PT Contoh Klien');

        app(DeactivateClient::class)->handle($ops, $updated, 'Kontrak berakhir', 'd1');
        expect(fn () => app(SaveClient::class)->handle($ops, $updated->fresh(), ['name' => 'Lain'], 'u2'))->toThrow(ValidationException::class);
    });

    it('needs CLI.manage, and respects scope', function () {
        expect(fn () => F::draft(O::user(['CLI.view'])))->toThrow(AuthorizationException::class);

        $client = F::active();
        $scoped = F::ops([['project', 7]]);
        expect(fn () => app(SaveClient::class)->handle($scoped, $client, ['name' => 'Tidak boleh'], 'u1'))->toThrow(AuthorizationException::class)
            ->and(fn () => F::draft($scoped, ['code' => 'LUAR']))->toThrow(AuthorizationException::class) // juga tidak boleh membuat klien baru
            ->and(Client::count())->toBe(1);
    });

    it('runs once for the same idempotency key', function () {
        $ops = F::ops();
        $make = fn () => app(SaveClient::class)->handle($ops, null, ['code' => 'ONCE', 'name' => 'Sekali'], 'same');

        expect($make())->not->toBeNull()->and($make())->toBeNull()->and(Client::count())->toBe(1);
    });
});

describe('contacts and the PIC', function () {
    it('keeps exactly one active primary contact: a new PIC demotes the old one', function () {
        $ops = F::ops();
        $client = F::draft($ops);
        $first = F::pic($ops, $client, ['name' => 'PIC Lama']);
        $second = F::pic($ops, $client, ['name' => 'PIC Baru']);

        expect($first->fresh()->is_primary)->toBeFalse()->and($second->fresh()->is_primary)->toBeTrue()->and($client->fresh()->contacts()->where('is_primary', true)->count())->toBe(1);
    });

    it('validates a contact: name, at least one channel, phone and email format', function (array $data) {
        $ops = F::ops();
        $client = F::draft($ops);

        expect(fn () => app(SaveClientContact::class)->handle($ops, $client, null, $data, 'k-'.uniqid()))->toThrow(ValidationException::class);
    })->with([
        'blank name' => [['name' => ' ', 'phone' => '0215550000']],
        'no phone and no email' => [['name' => 'X']],
        'bad phone' => [['name' => 'X', 'phone' => 'abc']],
        'bad email' => [['name' => 'X', 'email' => 'bukan-email']],
    ]);

    it('deactivates a non-primary contact instead of deleting it', function () {
        $ops = F::ops();
        $client = F::draft($ops);
        F::pic($ops, $client);
        $other = app(SaveClientContact::class)->handle($ops, $client, null, ['name' => 'Staf', 'phone' => '0215551111'], 'k1');

        app(SaveClientContact::class)->handle($ops, $client, $other, ['name' => 'Staf', 'phone' => '0215551111', 'is_active' => false], 'k2');

        expect($other->fresh()->is_active)->toBeFalse()->and($client->contacts()->count())->toBe(2);
    });

    it('does not let an ACTIVE client lose its PIC without a replacement', function () {
        $ops = F::ops();
        $client = F::active($ops);
        $pic = $client->primaryContact();

        expect(fn () => app(SaveClientContact::class)->handle($ops, $client, $pic, ['name' => $pic->name, 'phone' => $pic->phone, 'is_active' => false], 'k1'))->toThrow(ValidationException::class)
            ->and(fn () => app(SaveClientContact::class)->handle($ops, $client, $pic, ['name' => $pic->name, 'phone' => $pic->phone, 'is_primary' => false], 'k2'))->toThrow(ValidationException::class);

        $replacement = F::pic($ops, $client, ['name' => 'Pengganti']);
        app(SaveClientContact::class)->handle($ops, $client, $pic, ['name' => $pic->name, 'phone' => $pic->phone, 'is_active' => false], 'k3');
        expect($replacement->fresh()->is_primary)->toBeTrue()->and($pic->fresh()->is_active)->toBeFalse();
    });

    it('refuses a contact of another client and any change to an inactive client', function () {
        $ops = F::ops();
        $a = F::active($ops);
        $b = F::active($ops);
        $contactOfA = $a->primaryContact();

        expect(fn () => app(SaveClientContact::class)->handle($ops, $b, $contactOfA, ['name' => 'X', 'phone' => '0215550000'], 'k1'))->toThrow(ValidationException::class);

        app(DeactivateClient::class)->handle($ops, $b, 'selesai', 'd1');
        expect(fn () => F::pic($ops, $b->fresh()))->toThrow(ValidationException::class);
    });
});

describe('status (UAT-CLI)', function () {
    it('goes Draft -> Active -> Inactive with history, reason and audit; and can be reactivated with a reason', function () {
        $ops = F::ops();
        $client = F::draft($ops);

        expect(fn () => app(ActivateClient::class)->handle($ops, $client, null, 'a0'))->toThrow(ValidationException::class); // tanpa PIC
        F::pic($ops, $client);
        $active = app(ActivateClient::class)->handle($ops, $client, null, 'a1');
        expect($active->status)->toBe('active')->and($active->activated_at)->not->toBeNull();

        expect(fn () => app(DeactivateClient::class)->handle($ops, $active, ' ', 'd0'))->toThrow(ValidationException::class);
        $inactive = app(DeactivateClient::class)->handle($ops, $active, 'Kontrak berakhir', 'd1');
        expect($inactive->status)->toBe('inactive');

        expect(fn () => app(ActivateClient::class)->handle($ops, $inactive, null, 'a2'))->toThrow(ValidationException::class);
        expect(app(ActivateClient::class)->handle($ops, $inactive, 'Kontrak baru', 'a3')->status)->toBe('active');

        expect(ClientStatusChange::where('client_id', $client->id)->orderBy('id')->pluck('to_status')->all())->toBe(['draft', 'active', 'inactive', 'active']);
        expect(AuditLog::whereIn('action', ['client.activated', 'client.deactivated'])->where('critical', true)->count())->toBe(3);
    });

    it('UAT: an inactive (or draft) client cannot receive new projects, while its history stays', function () {
        $ops = F::ops();
        $client = F::active($ops);
        $gate = app(ClientGate::class);

        expect($gate->assertCanReceiveProjects($client)->id)->toBe($client->id);
        app(DeactivateClient::class)->handle($ops, $client, 'selesai', 'd1');

        expect(fn () => $gate->assertCanReceiveProjects($client))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveProjects(F::draft()))->toThrow(ValidationException::class)
            ->and(fn () => $gate->assertCanReceiveProjects(99999))->toThrow(ValidationException::class);
        expect(Client::count())->toBe(2)->and(ClientStatusChange::where('client_id', $client->id)->count())->toBe(3);
    });

    it('is append-only: status history cannot be edited or deleted', function () {
        $client = F::draft();
        $row = ClientStatusChange::where('client_id', $client->id)->first();

        expect(fn () => $row->update(['reason' => 'diubah']))->toThrow(RuntimeException::class)->and(fn () => $row->delete())->toThrow(RuntimeException::class);
    });
});

describe('closing a client with active projects (EX-CLI)', function () {
    it('refuses the normal deactivation while projects are active, naming them', function () {
        $ops = F::ops();
        $client = F::active($ops);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek Cleaning HQ'], ['id' => 2, 'name' => 'Proyek Security']]]);

        try {
            app(DeactivateClient::class)->handle($ops, $client, 'Tutup', 'd1');
            $this->fail('seharusnya ditolak');
        } catch (ValidationException $e) {
            expect($e->errors()['client'][0])->toContain('2')->and($e->errors()['client'][0])->toContain('Proyek Cleaning HQ');
        }
        expect($client->fresh()->status)->toBe('active');
    });

    it('closes through an official override approved by someone else; projects are not touched', function () {
        $ops = F::ops();
        $reviewer = F::reviewer();
        $client = F::active($ops);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek A']]]);

        $request = app(RequestClosureOverride::class)->handle($ops, $client, 'Klien memutus kontrak', 'o1');

        expect($request->transaction_type)->toBe('cli.closure')->and($client->fresh()->status)->toBe('active');
        app(ApprovalEngine::class)->decide($request, $reviewer, 'approve', null, 'd1');

        $closed = $client->fresh();
        $change = ClientStatusChange::where('client_id', $client->id)->latest('id')->first();
        expect($closed->status)->toBe('inactive')->and($change->via)->toBe('override')->and($change->reason)->toBe('Klien memutus kontrak')->and($change->actor_id)->toBe($reviewer->id)
            ->and(app(ClientIntegrations::class)->activeProjects($client->id))->toHaveCount(1);
        expect(AuditLog::where('action', 'client.deactivated')->latest('id')->first()->metadata['via'])->toBe('override');
    });

    it('keeps the client active when the override is rejected, and does not let the maker approve it', function () {
        $both = O::user(['CLI.view', 'CLI.manage', 'CLI.review']);
        $client = F::active($both);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek A']]]);
        $request = app(RequestClosureOverride::class)->handle($both, $client, 'Alasan', 'o1');

        expect(fn () => app(ApprovalEngine::class)->decide($request, $both, 'approve', null, 'd1'))->toThrow(SelfApprovalException::class);

        app(ApprovalEngine::class)->decide($request, F::reviewer(), 'reject', 'Belum waktunya', 'd2');
        expect($client->fresh()->status)->toBe('active')->and($request->fresh()->status)->toBe('rejected');
    });

    it('needs a reason, only for active clients with active projects, once at a time', function () {
        $ops = F::ops();
        $client = F::active($ops);
        $request = fn (string $key, string $reason = 'Alasan') => app(RequestClosureOverride::class)->handle($ops, $client, $reason, $key);

        expect(fn () => $request('o0'))->toThrow(ValidationException::class); // tanpa proyek aktif: pakai Nonaktifkan biasa
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek A']]]);
        expect(fn () => $request('o1', ' '))->toThrow(ValidationException::class);
        $request('o2');
        expect(fn () => $request('o3'))->toThrow(ValidationException::class)
            ->and(fn () => app(RequestClosureOverride::class)->handle(O::user(['CLI.view']), $client, 'x', 'o4'))->toThrow(AuthorizationException::class);
    });

    it('refuses to apply an approved override if the client is no longer active', function () {
        $ops = F::ops();
        $client = F::active($ops);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek A']]]);
        $request = app(RequestClosureOverride::class)->handle($ops, $client, 'Alasan', 'o1');
        Client::whereKey($client->id)->update(['status' => 'inactive']);

        expect(fn () => app(ApprovalEngine::class)->decide($request, F::reviewer(), 'approve', null, 'd1'))->toThrow(ValidationException::class);
        expect($request->fresh()->status)->toBe('in_review');
        expect(ApprovalRequest::where('transaction_type', 'cli.closure')->count())->toBe(1);
    });
});
