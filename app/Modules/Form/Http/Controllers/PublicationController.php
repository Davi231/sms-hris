<?php

namespace App\Modules\Form\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\RetireFormTemplate;
use App\Modules\Form\FormAccess;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Terbit dan pensiun (FRM.publish, scope perusahaan). */
class PublicationController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly FormAccess $access) {}

    public function publish(Request $request, FormTemplate $template, PublishFormVersion $publish): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('FRM.publish', $this->access->company());
        $draft = $template->draft() ?? abort(404);
        // Dialog konfirmasi mengirim catatan perubahan sebagai `reason`.
        $data = $request->validate(['effective_from' => ['required', 'string', 'max:10'], 'reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $publish->handle($request->user(), $draft, ['effective_from' => $data['effective_from'], 'note' => $data['reason']], $data['key'], $version), 'frm::frm.ui.published_ok', route('frm.show', $template));
    }

    public function retire(Request $request, FormTemplate $template, RetireFormTemplate $retire): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('FRM.publish', $this->access->company());
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $retire->handle($request->user(), $template, $data['reason'], $data['key'], $version), 'frm::frm.ui.retired_ok', route('frm.show', $template));
    }
}
