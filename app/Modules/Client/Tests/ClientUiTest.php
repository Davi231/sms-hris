<?php

use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\ClientScope;
use App\Modules\Client\Models\Client;
use App\Modules\Document\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ClientFixtures as F;
use Tests\Support\OrgFixtures as O;
use Tests\Support\Version as V;

/*
| UI-CLI-01 (/clients): direktori dengan filter, ringkasan "belum tersedia" tanpa PRO/ASN, scope lewat penyedia, alur status, kontak, override, dan dokumen.
*/

beforeEach(fn () => F::boot());

function clientTitles($response): array
{
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/s', $response->getContent(), $m);
    $titles = array_map(fn ($t) => trim(html_entity_decode(strip_tags($t))), $m[1]);

    return array_values(array_diff($titles, [__('cli::cli.ui.add')]));
}

describe('directory', function () {
    it('lists clients with filters, the PIC, and the active project count from PRO', function () {
        $ops = F::ops();
        F::active($ops, ['code' => 'ALFA', 'name' => 'PT Alfa']);
        F::draft($ops, ['code' => 'BETA', 'name' => 'PT Beta']);

        $page = $this->actingAs($ops)->get(route('cli.index'));
        expect(clientTitles($page))->toBe(['PT Alfa', 'PT Beta']);
        $page->assertSee('Rina PIC')->assertSee(__('cli::cli.ui.projects_active'))->assertDontSee(__('cli::cli.ui.not_available'));
        expect(clientTitles($this->actingAs($ops)->get(route('cli.index', ['status' => 'draft']))))->toBe(['PT Beta'])
            ->and(clientTitles($this->actingAs($ops)->get(route('cli.index', ['search' => 'rina']))))->toBe(['PT Alfa'])
            ->and(clientTitles($this->actingAs($ops)->get(route('cli.index', ['search' => 'beta']))))->toBe(['PT Beta']);
        $this->actingAs($ops)->get(route('cli.index', ['search' => 'tidak-ada-sama-sekali']))->assertSee(__('common.ui.empty_no_results_title'));
    });

    it('shows an empty state first, and hides the add form from a viewer', function () {
        $viewer = O::user(['CLI.view']);

        $this->actingAs($viewer)->get(route('cli.index'))->assertOk()->assertSee(__('cli::cli.ui.empty_title'))->assertDontSee(__('cli::cli.ui.add'));
        $this->actingAs(F::ops())->get(route('cli.index'))->assertSee(__('cli::cli.ui.add'));
    });

    it('counts active projects from every registered provider', function () {
        app()->instance(ClientIntegrations::class, new ClientIntegrations); // tanpa penyedia ASN: tenaga ditempatkan belum tersedia
        $ops = F::ops();
        $client = F::active($ops, ['name' => 'PT Proyek']);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek Satu'], ['id' => 2, 'name' => 'Proyek Dua']]]);

        $this->actingAs($ops)->get(route('cli.index'))->assertOk()->assertDontSee(__('cli::cli.ui.not_available'));
        $this->actingAs($ops)->get(route('cli.show', [$client, 'tab' => 'summary']))->assertSee('Proyek Satu')->assertSee('Proyek Dua')->assertSee(__('cli::cli.ui.unavailable_note')); // tenaga ditempatkan belum tersedia
    });
});

describe('scope', function () {
    it('sees nothing but company scope until PRO registers its scope provider; then clients of the projects in scope', function () {
        $ops = F::ops();
        $a = F::active($ops, ['name' => 'PT Satu']);
        $b = F::active($ops, ['name' => 'PT Dua']);
        $scoped = F::ops([['project', 7]]);

        expect(clientTitles($this->actingAs($scoped)->get(route('cli.index'))))->toBe([]);

        app(ClientIntegrations::class)->registerScope(
            fn (int $clientId) => $clientId === $a->id ? ['project' => [7]] : ['project' => [8]],
            fn (string $type, int $ref) => $type === 'project' && $ref === 7 ? [$a->id] : [],
        );

        expect(clientTitles($this->actingAs($scoped)->get(route('cli.index'))))->toBe(['PT Satu']);
        $this->actingAs($scoped)->get(route('cli.show', $a))->assertOk();
        $this->actingAs($scoped)->get(route('cli.show', $b))->assertNotFound();
        expect(app(ClientScope::class)->apply(Client::query(), F::ops(), 'CLI.view')->count())->toBe(2);
    });
});

describe('workflow through the pages', function () {
    it('creates a draft, adds the PIC, activates, and deactivates with a reason', function () {
        $ops = F::ops();

        $this->actingAs($ops)->post(route('cli.store'), ['code' => 'mjj', 'name' => 'PT Maju Jaya', 'address' => 'Jl. Sudirman', 'key' => 'u1'])->assertSessionHas('feedback.type', 'success');
        $client = Client::sole();
        $this->actingAs($ops)->post(route('cli.activate', $client), ['key' => 'a0'])->assertSessionHasErrors('client'); // tanpa PIC
        $this->actingAs($ops)->post(route('cli.contacts.store', $client), ['name' => 'Budi PIC', 'phone' => '0215550101', 'is_primary' => '1', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($ops)->get(route('cli.show', [$client, 'tab' => 'contacts']))->assertOk()->assertSee('Budi PIC')->assertSee(__('cli::cli.ui.pic'));
        $this->actingAs($ops)->post(route('cli.activate', $client), ['key' => 'a1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($ops)->post(route('cli.deactivate', $client), ['key' => 'd0'])->assertSessionHasErrors('reason');
        $this->actingAs($ops)->post(route('cli.deactivate', $client), ['reason' => 'Kontrak selesai', 'key' => 'd1'])->assertSessionHas('feedback.type', 'success');

        expect($client->fresh()->status)->toBe('inactive');
        $this->actingAs($ops)->get(route('cli.show', $client))->assertSee('Kontrak selesai')->assertSee(__('cli::cli.ui.reactivate'));
    });

    it('shows validation errors inline and keeps nothing', function () {
        $this->actingAs(F::ops())->post(route('cli.store'), ['code' => 'a b', 'name' => 'X', 'key' => 'u1'])->assertSessionHasErrors('code');
        expect(Client::count())->toBe(0);
    });

    it('shows the impact with active projects, requests an override, and the reviewer closes it from the approvals page', function () {
        $ops = F::ops();
        $reviewer = F::reviewer();
        $client = F::active($ops, ['name' => 'PT Tutup']);
        F::projects([$client->id => [['id' => 1, 'name' => 'Proyek Berjalan']]]);

        $this->actingAs($ops)->get(route('cli.show', $client))->assertSee('Proyek Berjalan')->assertSee(__('cli::cli.ui.override'));
        $this->actingAs($ops)->post(route('cli.deactivate', $client), ['reason' => 'Tutup', 'key' => 'd1'])->assertSessionHasErrors('client');
        $this->actingAs($ops)->post(route('cli.override', $client), ['reason' => 'Klien memutus kontrak', 'key' => 'o1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($ops)->get(route('cli.show', $client))->assertSee(__('cli::cli.ui.override_pending'));

        $request = ApprovalRequest::where('transaction_type', 'cli.closure')->sole();
        $this->actingAs($reviewer)->get(route('approvals.index'))->assertSee('PT Tutup')->assertSee(__('apr::apr.types.cli.closure'));
        $this->actingAs($reviewer)->post(route('approvals.decide', $request->public_id), ['decision' => 'approve', 'key' => 'd2', 'version' => $request->lock_version])->assertSessionHas('feedback.type', 'success');

        expect($client->fresh()->status)->toBe('inactive');
        $this->actingAs($ops)->get(route('cli.show', $client))->assertSee(__('cli::cli.ui.via_override'));
    });

    it('edits a contact through the page and refuses to drop the PIC of an active client', function () {
        $ops = F::ops();
        $client = F::active($ops);
        $pic = $client->primaryContact();

        $this->actingAs($ops)->post(route('cli.contacts.update', [$client, $pic]), ['version' => V::of($pic)] + ['name' => $pic->name, 'phone' => $pic->phone, 'is_primary' => '1', 'is_active' => '1', 'position' => 'Direktur', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        expect($pic->fresh()->position)->toBe('Direktur');
        $this->actingAs($ops)->post(route('cli.contacts.update', [$client, $pic]), ['version' => V::of($pic)] + ['name' => $pic->name, 'phone' => $pic->phone, 'is_active' => '1', 'key' => 'c2'])->assertSessionHasErrors('is_primary');
        expect($pic->fresh()->is_primary)->toBeTrue();
    });
});

describe('documents tab', function () {
    it('uploads a cooperation agreement for the client with the owner derived on the server, visible only with DOC.view', function () {
        Storage::fake('documents');
        $ops = F::ops();
        $docs = O::user(['CLI.view', 'DOC.create', 'DOC.view']);
        $client = F::active($ops, ['name' => 'PT Dokumen']);

        $this->actingAs($docs)->post(route('documents.store'), ['client_id' => $client->id, 'category' => 'agreement', 'title' => 'Perjanjian 2026', 'key' => 'd1',
            'file' => UploadedFile::fake()->createWithContent('pks.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF")])->assertRedirect(route('cli.show', [$client, 'tab' => 'documents']));

        $document = Document::sole();
        expect($document->owner_type)->toBe('client')->and($document->owner_id)->toBe($client->id)->and($document->category)->toBe('agreement');
        $this->actingAs($docs)->get(route('cli.show', [$client, 'tab' => 'documents']))->assertOk()->assertSee('Perjanjian 2026');
        $this->actingAs($ops)->get(route('cli.show', [$client, 'tab' => 'documents']))->assertSee(__('cli::cli.ui.no_doc_access'))->assertDontSee('Perjanjian 2026');
        $this->actingAs($docs)->post(route('documents.store'), ['client_id' => 99999, 'category' => 'agreement', 'key' => 'd2', 'file' => UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n%%EOF")])->assertNotFound();
    });
});
