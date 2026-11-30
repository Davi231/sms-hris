<?php

namespace App\Modules\Document\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Document\Actions\ArchiveDocument;
use App\Modules\Document\Actions\UploadDocument;
use App\Modules\Document\Actions\UploadNewVersion;
use App\Modules\Document\DocumentAccess;
use App\Modules\Document\DocumentCategories;
use App\Modules\Document\DocumentOwners;
use App\Modules\Document\DocumentScope;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** UI-DOC-01 (`/documents`, portal Management dan Employee). Daftar dibatasi scope; objek di luar scope = 404, tanpa izin = 403. */
class DocumentController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, DocumentScope $scope)
    {
        $category = (string) $request->query('category', '');
        $search = trim((string) $request->query('search', ''));
        $state = $request->query('state') === 'archived' ? 'archived' : 'active';
        $expired = $request->boolean('retention_due');

        $rows = $scope->apply(Document::query(), $request->user(), 'DOC.view')->with('current')->where('status', $state)
            ->when(DocumentCategories::has($category), fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhereHas('versions', fn ($v) => $v->where('original_name', 'like', '%'.addcslashes($search, '%_\\').'%'))))
            ->when($expired, fn ($q) => $q->whereNotNull('retention_until')->whereDate('retention_until', '<', BusinessDate::today()))
            ->latest('id')->paginate(15)->withPath($request->url())->appends($request->query());

        return view('doc::index', [
            'rows' => $rows, 'category' => $category, 'search' => $search, 'state' => $state, 'expired' => $expired,
            'canCreate' => Access::allows('DOC.create'), 'categories' => DocumentCategories::keys(),
        ]);
    }

    public function show(Request $request, Document $document)
    {
        Gate::forUser($request->user())->authorize('DOC.view', $document);

        return view('doc::show', [
            'document' => $document, 'versions' => $document->versions()->get(),
            'canUpdate' => Access::allows('DOC.update', $document), 'canDownload' => Access::allows('DOC.download', $document), 'canArchive' => Access::allows('DOC.archive', $document),
            'uploaders' => User::query()->whereIn('id', $document->versions()->pluck('uploaded_by'))->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, UploadDocument $upload): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file'], 'category' => ['required', 'string', 'max:40'], 'title' => ['nullable', 'string', 'max:160'], 'owner_email' => ['nullable', 'email', 'max:190'],
            'employee_id' => ['nullable', 'integer', 'min:1'], 'client_id' => ['nullable', 'integer', 'min:1'], 'unit_id' => ['nullable', 'integer', 'min:1'], 'region_id' => ['nullable', 'integer', 'min:1'], 'project_id' => ['nullable', 'integer', 'min:1'], 'site_id' => ['nullable', 'integer', 'min:1'],
            'key' => ['required', 'string', 'max:100'],
        ]);

        if (! empty($data['employee_id'])) {
            // Dokumen employee: pemilik dan scope diturunkan di SERVER dari data employee (kiriman klien untuk unit/pemilik diabaikan).
            $resolved = app(DocumentOwners::class)->resolve('employee', (int) $data['employee_id']) ?? abort(404);
            $meta = ['category' => $data['category'], 'title' => $data['title'] ?? null, 'owner_type' => 'employee'] + array_filter($resolved, fn ($v) => $v !== null);
            $redirect = route('emp.show', [(int) $data['employee_id'], 'tab' => 'documents']);
        } elseif (! empty($data['client_id'])) {
            $resolved = app(DocumentOwners::class)->resolve('client', (int) $data['client_id']) ?? abort(404);
            $meta = ['category' => $data['category'], 'title' => $data['title'] ?? null, 'owner_type' => 'client'] + array_filter($resolved, fn ($v) => $v !== null);
            $redirect = route('cli.show', [(int) $data['client_id'], 'tab' => 'documents']);
        } else {
            $owner = $request->user();
            if (! empty($data['owner_email'])) {
                $owner = User::query()->where('email', $data['owner_email'])->first() ?? throw ValidationException::withMessages(['owner_email' => __('doc::doc.errors.owner_not_found')]);
            }

            $meta = ['category' => $data['category'], 'title' => $data['title'] ?? null, 'owner_type' => 'user', 'owner_id' => $owner->id, 'owner_user_id' => $owner->id]
                + array_filter(array_intersect_key($data, array_flip(['unit_id', 'region_id', 'project_id', 'site_id'])), fn ($v) => $v !== null);
            $redirect = route('documents.index');
        }

        return $this->act(function () use ($upload, $request, $data, $meta) {
            $version = $upload->handle($request->user(), $request->file('file'), $meta, $data['key']);

            return $version?->document;
        }, 'doc::doc.ui.uploaded_ok', $redirect);
    }

    public function newVersion(Request $request, Document $document, UploadNewVersion $upload): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('DOC.view', $document); // di luar scope = 404 sebelum apa pun
        $data = $request->validate(['file' => ['required', 'file'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $upload->handle($request->user(), $document, $request->file('file'), $data['key']), 'doc::doc.ui.version_ok', route('documents.show', $document));
    }

    public function archive(Request $request, Document $document, ArchiveDocument $archive): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('DOC.view', $document);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $archive->handle($request->user(), $document, $data['reason'], $data['key']), 'doc::doc.ui.archived_ok', route('documents.show', $document));
    }

    /** Menerbitkan tautan bertanda tangan berumur pendek setelah izin diperiksa, lalu mengarahkan ke sana. */
    public function access(Request $request, DocumentVersion $version, DocumentAccess $access): RedirectResponse
    {
        $mode = in_array($request->query('mode'), DocumentAccess::MODES, true) ? $request->query('mode') : 'download';
        $access->authorize($request->user(), $version->load('document'), $mode);

        return redirect()->to($access->signedUrl($request->user(), $version, $mode));
    }
}
