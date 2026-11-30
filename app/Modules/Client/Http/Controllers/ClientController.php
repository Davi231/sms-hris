<?php

namespace App\Modules\Client\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Client\Actions\ActivateClient;
use App\Modules\Client\Actions\DeactivateClient;
use App\Modules\Client\Actions\RequestClosureOverride;
use App\Modules\Client\Actions\SaveClient;
use App\Modules\Client\Actions\SaveClientContact;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\ClientScope;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientCloseRequest;
use App\Modules\Client\Models\ClientContact;
use App\Modules\Document\DocumentScope;
use App\Modules\Document\Models\Document;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** UI-CLI-01 (`/clients`, portal Management). Daftar dibatasi scope (ClientScope); objek di luar scope = 404, tanpa izin = 403. Semua perubahan lewat Action. */
class ClientController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ClientIntegrations $integrations) {}

    public function index(Request $request, ClientScope $scope)
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['draft', 'active', 'inactive'], true) ? $request->query('status') : '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = $scope->apply(Client::query()->with('contacts'), $request->user(), 'CLI.view')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhereHas('contacts', fn ($c) => $c->where('is_primary', true)->where('name', 'like', $like))))
            ->orderBy('code')->paginate(15)->withPath($request->url())->appends($request->query());

        $reach = $scope->reach($request->user(), 'CLI.view');
        $rows->getCollection()->transform(function (Client $c) use ($reach) {
            $c->setAttribute('projects_active', $this->integrations->summary($c->id, $reach)['projects_active']);

            return $c;
        });

        return view('cli::index', ['rows' => $rows, 'search' => $search, 'status' => $status, 'canManage' => Access::allows('CLI.manage', new SimulatedResource)]); // buat klien baru: hanya scope company
    }

    public function show(Request $request, Client $client, DocumentScope $documents, ClientScope $scope)
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $tab = in_array($request->query('tab'), ['contacts', 'documents', 'summary'], true) ? $request->query('tab') : 'profile';

        // Yang ditampilkan mengikuti scope; ada-tidaknya proyek berjalan (penentu tombol penutupan) dihitung dari semuanya.
        $reach = $scope->reach($request->user(), 'CLI.view');
        $projects = $this->integrations->activeProjects($client->id, $reach);
        $running = $this->integrations->activeProjects($client->id);

        return view('cli::show', [
            'client' => $client->load(['contacts', 'history']), 'tab' => $tab, 'summary' => $this->integrations->summary($client->id, $reach), 'projects' => $projects,
            'hasRunning' => $running !== [], 'hasHidden' => count($running) > count($projects), 'scoped' => $reach !== null,
            'hasProjectProvider' => $this->integrations->hasProjectProvider(), 'canManage' => Access::allows('CLI.manage', $client), 'canReview' => Access::allows('CLI.review', $client),
            'docView' => Access::allows('DOC.view'), 'docCreate' => Access::allows('DOC.create'),
            'documents' => $tab === 'documents' && Access::allows('DOC.view')
                ? $documents->apply(Document::query()->where('owner_type', 'client')->where('owner_id', $client->id), $request->user(), 'DOC.view')->latest('id')->limit(50)->get() : collect(),
            'pendingClose' => $client->hasMany(ClientCloseRequest::class)->where('status', 'in_review')->latest('id')->first(),
        ]);
    }

    public function store(Request $request, SaveClient $save): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:1000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'cli::cli.ui.created_ok', route('cli.index'));
    }

    public function update(Request $request, Client $client, SaveClient $save): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:1000'], 'key' => ['required', 'string', 'max:100']]);

        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $client, $data, $data['key'], $version), 'cli::cli.ui.saved_ok', route('cli.show', $client));
    }

    public function saveContact(Request $request, Client $client, SaveClientContact $save, ?ClientContact $contact = null): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'position' => ['nullable', 'string', 'max:100'], 'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'string', 'max:190'],
            'is_primary' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean'], 'key' => ['required', 'string', 'max:100']]);
        $data['is_primary'] = $request->boolean('is_primary');
        $data['is_active'] = $contact === null ? true : $request->boolean('is_active');

        // Kontak baru tidak punya versi sebelumnya.
        $version = $contact === null ? null : $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $client, $contact, $data, $data['key'], $version), 'cli::cli.ui.saved_ok', route('cli.show', [$client, 'tab' => 'contacts']));
    }

    public function activate(Request $request, Client $client, ActivateClient $activate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $activate->handle($request->user(), $client, $data['reason'] ?? null, $data['key']), 'cli::cli.ui.activated_ok', route('cli.show', $client));
    }

    public function deactivate(Request $request, Client $client, DeactivateClient $deactivate): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $deactivate->handle($request->user(), $client, $data['reason'], $data['key']), 'cli::cli.ui.deactivated_ok', route('cli.show', $client));
    }

    public function override(Request $request, Client $client, RequestClosureOverride $override): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CLI.view', $client);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $override->handle($request->user(), $client, $data['reason'], $data['key']), 'cli::cli.ui.override_ok', route('cli.show', $client));
    }
}
