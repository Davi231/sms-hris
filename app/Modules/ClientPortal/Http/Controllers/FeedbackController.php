<?php

namespace App\Modules\ClientPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClientPortal\Actions\RespondFeedback;
use App\Modules\ClientPortal\Models\Feedback;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\ScopeRefs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: evaluasi dari klien sesuai scope proyek atau site. */
class FeedbackController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, ScopeRefs $scope)
    {
        $user = $request->user();
        $refs = $scope->for($user, 'CPT.view');
        $rows = Feedback::query()->when($refs !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('project_id', $refs['project'])->orWhereIn('site_id', $refs['site'])))
            ->with(['project', 'site', 'author'])->orderByRaw("status = 'responded'")->orderByDesc('id')->paginate(20);

        return view('cpt::feedback_list', ['rows' => $rows, 'canRespond' => fn (Feedback $item) => $item->status === 'new' && Gate::forUser($user)->allows('CPT.review', $item)]);
    }

    public function respond(Request $request, Feedback $feedback, RespondFeedback $respond): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('CPT.view', $feedback);
        $data = $request->validate(['response' => ['required', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $respond->handle($request->user(), $feedback, $data['response'], $data['key']), 'cpt::cpt.ui.sent_ok');
    }
}
