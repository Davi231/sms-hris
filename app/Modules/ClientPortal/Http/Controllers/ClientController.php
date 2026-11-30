<?php

namespace App\Modules\ClientPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\ClientPortal\Actions\SubmitFeedback;
use App\Modules\ClientPortal\ClientReport;
use App\Modules\ClientPortal\ClientScope;
use App\Modules\ClientPortal\Models\Feedback;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Export\Csv;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Klien: hanya proyek dan site milik PIC. Proyek lain: 404. */
class ClientController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ClientScope $scope, private readonly ClientReport $report) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $projects = $this->scope->projects($user);
        $project = $this->selected($request, $projects);
        $filters = $this->report->filters($request->query());

        return view('cpt::home', ['projects' => $projects, 'project' => $project, 'filters' => $filters,
            'sites' => $project ? $this->sites($user, $project) : [],
            'fulfillment' => $project ? $this->report->fulfillment($user, $project, $filters) : collect(),
            'placements' => $project ? $this->report->placements($user, $project, $filters) : collect(),
            'attendance' => $project ? $this->report->attendance($user, $project, $filters) : collect(),
            'reports' => $project ? $this->report->reports($user, $project, $filters) : collect(),
            'feedback' => $project ? Feedback::query()->where('project_id', $project->id)->where('user_id', $user->getKey())->orderByDesc('id')->limit(10)->get() : collect(),
            'canFeedback' => Gate::forUser($user)->allows('CPT.feedback')]);
    }

    public function export(Request $request, AuditLogger $audit)
    {
        $user = $request->user();
        $project = $this->selected($request, $this->scope->projects($user));
        abort_if($project === null, 404);
        $filters = $this->report->filters($request->query());
        $rows = $this->report->placements($user, $project, $filters);
        $audit->record('client.placements.exported', actor: $user, object: $project, critical: true, metadata: ['rows' => $rows->count(), 'filters' => $filters]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['employee', 'position', 'site', 'since'], ',', '"', '');

            foreach ($rows->take(Csv::MAX_ROWS) as $row) {
                fputcsv($out, array_map(fn ($v) => Csv::cell($v), array_values($row)), ',', '"', '');
            }

            fclose($out);
        }, $project->code.'-'.$filters['to'].'.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    public function feedback(Request $request, SubmitFeedback $submit): RedirectResponse
    {
        $data = $request->validate(['project_id' => ['required', 'integer'], 'site_id' => ['nullable', 'integer'], 'rating' => ['nullable', 'string', 'max:1'], 'message' => ['required', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $submit->handle($request->user(), $data, $data['key']), 'cpt::cpt.ui.sent_ok');
    }

    private function selected(Request $request, $projects): ?Project
    {
        $id = $request->query('project');

        if ($id === null || $id === '') {
            return $projects->first();
        }

        // UAT-CPT: proyek di luar milik PIC diperlakukan tidak ada.
        return $projects->firstWhere('id', (int) $id) ?? abort(404);
    }

    /** @return array<int, string> */
    private function sites($user, Project $project): array
    {
        $allowed = $this->scope->sites($user, $project->id);

        return Site::query()->whereIn('id', Assignment::query()->whereNull('cancelled_at')->where('project_id', $project->id)->select('site_id'))
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->pluck('name', 'id')->all();
    }
}
