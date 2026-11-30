<?php

namespace App\Modules\Form\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Form\Actions\CreateFormTemplate;
use App\Modules\Form\Actions\DiscardFormDraft;
use App\Modules\Form\Actions\MoveFormField;
use App\Modules\Form\Actions\RemoveFormField;
use App\Modules\Form\Actions\SaveFormDraft;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Form\Actions\StartFormDraft;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Penyusunan template (FRM.configure, scope perusahaan). Izin diperiksa lebih dulu agar di luar scope = 404; perubahan lewat Action. */
class DraftController extends Controller
{
    use RespondsWithFeedback;

    private const FIELD_RULES = ['type' => ['required', 'string', 'max:12'], 'label' => ['nullable', 'string', 'max:200'], 'help' => ['nullable', 'string', 'max:300'], 'required' => ['nullable', 'boolean'],
        'max_length' => ['nullable', 'string', 'max:6'], 'min' => ['nullable', 'string', 'max:20'], 'max' => ['nullable', 'string', 'max:20'], 'options' => ['nullable', 'string', 'max:8000'],
        'min_photos' => ['nullable', 'string', 'max:3'], 'max_photos' => ['nullable', 'string', 'max:3'], 'key' => ['required', 'string', 'max:100']];

    public function __construct(private readonly FormAccess $access) {}

    public function store(Request $request, CreateFormTemplate $create): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $created = null;
        $response = $this->act(function () use ($create, $request, $data, &$created) {
            return $created = $create->handle($request->user(), $data, $data['key']);
        }, 'frm::frm.ui.created_ok', route('frm.index'));

        return $created ? $response->setTargetUrl(route('frm.show', $created)) : $response;
    }

    public function start(Request $request, FormTemplate $template, StartFormDraft $start): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $start->handle($request->user(), $template, $data['key']), 'frm::frm.ui.draft_started_ok', route('frm.show', $template));
    }

    public function update(Request $request, FormTemplate $template, SaveFormDraft $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $draft, $data, $data['key'], $version), 'frm::frm.ui.saved_ok', route('frm.show', $template));
    }

    public function discard(Request $request, FormTemplate $template, DiscardFormDraft $discard): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $discard->handle($request->user(), $draft, $data['reason'], $data['key'], $version), 'frm::frm.ui.discarded_ok', route('frm.show', $template));
    }

    public function storeField(Request $request, FormTemplate $template, SaveFormField $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->draft($template);
        $data = $request->validate(self::FIELD_RULES);

        return $this->act(fn () => $save->handle($request->user(), $draft, null, $data, $data['key']), 'frm::frm.ui.field_saved_ok', route('frm.show', $template));
    }

    public function updateField(Request $request, FormTemplate $template, FormField $field, SaveFormField $save): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $draft = $this->own($template, $field);
        $data = $request->validate(self::FIELD_RULES);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $draft, $field, $data, $data['key'], $version), 'frm::frm.ui.field_saved_ok', route('frm.show', $template));
    }

    public function moveField(Request $request, FormTemplate $template, FormField $field, MoveFormField $move): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $this->own($template, $field);
        $data = $request->validate(['direction' => ['required', 'in:up,down'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $move->handle($request->user(), $field, $data['direction'], $data['key'], $version), 'frm::frm.ui.moved_ok', route('frm.show', $template));
    }

    public function removeField(Request $request, FormTemplate $template, FormField $field, RemoveFormField $remove): RedirectResponse
    {
        $this->authorizeConfigure($request);
        $this->own($template, $field);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $remove->handle($request->user(), $field, $data['key'], $version, $data['reason']), 'frm::frm.ui.field_removed_ok', route('frm.show', $template));
    }

    private function authorizeConfigure(Request $request): void
    {
        Gate::forUser($request->user())->authorize('FRM.configure', $this->access->company());
    }

    private function draft(FormTemplate $template): FormTemplateVersion
    {
        return $template->draft() ?? abort(404);
    }

    private function own(FormTemplate $template, FormField $field): FormTemplateVersion
    {
        abort_if($field->version->template_id !== $template->id, 404);

        return $field->version;
    }
}
