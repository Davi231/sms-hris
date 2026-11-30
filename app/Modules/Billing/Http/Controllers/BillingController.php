<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\PositionNames;
use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Billing\Actions\ProgressInvoice;
use App\Modules\Billing\Actions\SaveRate;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Rate;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Project\Models\Project;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Documents\SimplePdf;
use App\Support\Export\Csv;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\ScopeRefs;
use App\Support\Scope\SimulatedResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Management: tarif, draf, reviu, persetujuan, penerbitan, dan ekspor invoice jasa, dibatasi scope proyek. */
class BillingController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly ScopeRefs $scope) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $projects = $this->projects($user, 'BIL.view');
        $status = in_array($request->query('status'), Invoice::STATUSES, true) ? $request->query('status') : '';
        $project = (int) $request->query('project') ?: null;
        $rows = Invoice::query()->whereIn('project_id', $projects->pluck('id'))->when($status !== '', fn ($q) => $q->where('status', $status))->when($project, fn ($q, $id) => $q->where('project_id', $id))
            ->with('project.client')->orderByDesc('id')->paginate(20)->withPath($request->url())->appends($request->query());

        return view('bil::index', ['rows' => $rows, 'status' => $status, 'project' => $project, 'projects' => $projects, 'manageable' => $this->projects($user, 'BIL.manage')]);
    }

    public function show(Request $request, Invoice $invoice)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('BIL.view', $invoice);
        $status = $invoice->getAttribute('status');
        $scoped = new SimulatedResource($invoice->scopeAttributes());

        return view('bil::show', ['invoice' => $invoice->load(['project.client', 'lines', 'source']),
            'canEdit' => in_array($status, Invoice::EDITABLE, true) && Gate::forUser($user)->allows('BIL.manage', $scoped),
            'canDecide' => $status === 'in_review' && Gate::forUser($user)->allows('BIL.approve', $invoice) && ! in_array((int) $user->getKey(), $invoice->shapers(), true),
            'steps' => collect(ProgressInvoice::STEPS)->filter(fn (array $s, string $name) => in_array($status, $s[1], true) && Gate::forUser($user)->allows($s[0], $scoped)
                && ! ($name === 'review' && in_array((int) $user->getKey(), $invoice->shapers(), true)))->keys(),
            'canExport' => in_array($status, ['issued', 'paid'], true) && Gate::forUser($user)->allows('BIL.export', $scoped)]);
    }

    public function rates(Request $request, PositionNames $names)
    {
        $user = $request->user();
        $projects = $this->projects($user, 'BIL.view');
        $rates = Rate::query()->whereIn('project_id', $projects->pluck('id'))->orderBy('project_id')->orderByDesc('effective_from')->orderByDesc('id')->get();

        return view('bil::rates', ['rates' => $rates, 'projects' => $projects->keyBy('id'), 'manageable' => $this->projects($user, 'BIL.manage'), 'positions' => $names->for(OrgPosition::query()->pluck('id')->all())]);
    }

    public function storeRate(Request $request, SaveRate $save): RedirectResponse
    {
        $data = $request->validate(['project_id' => ['required', 'integer'], 'position_id' => ['nullable', 'integer'], 'unit' => ['required', 'string'], 'rate' => ['required', 'string', 'max:13'], 'effective_from' => ['required', 'string'], 'key' => ['required', 'string', 'max:100']]);
        $project = Project::query()->findOrFail($data['project_id']);
        Gate::forUser($request->user())->authorize('BIL.manage', new SimulatedResource(['project' => [$project->id]]));

        return $this->act(fn () => $save->handle($request->user(), $project, $data, $data['key']), 'bil::bil.ui.done_ok', route('bil.rates'));
    }

    public function store(Request $request, CreateInvoice $create): RedirectResponse
    {
        $data = $request->validate(['project_id' => ['nullable', 'integer'], 'month' => ['nullable', 'string', 'max:7'], 'source_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        // Pemeriksaan jangkauan di depan agar proyek di luar scope tampak tidak ada.
        $target = ($data['source_id'] ?? null) ? Invoice::query()->findOrFail($data['source_id'])->project_id : Project::query()->findOrFail((int) ($data['project_id'] ?? 0))->id;
        Gate::forUser($request->user())->authorize('BIL.manage', new SimulatedResource(['project' => [$target]]));

        return $this->act(fn () => $create->handle($request->user(), $data, $data['key']), 'bil::bil.ui.done_ok', route('bil.index'));
    }

    public function edit(Request $request, Invoice $invoice, string $action, EditInvoice $edit): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('BIL.view', $invoice);
        $data = $request->validate(['description' => ['nullable', 'string', 'max:200'], 'quantity' => ['nullable', 'string', 'max:8'], 'rate' => ['nullable', 'string', 'max:13'], 'reason' => ['nullable', 'string', 'max:500'], 'line_id' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $edit->handle($request->user(), $invoice, $action, $data, $data['key']), 'bil::bil.ui.done_ok');
    }

    public function step(Request $request, Invoice $invoice, string $step, ProgressInvoice $progress): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('BIL.view', $invoice);
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $progress->handle($request->user(), $invoice, $step, $data, $data['key']), 'bil::bil.ui.done_ok');
    }

    public function decide(Request $request, Invoice $invoice, ApprovalEngine $engine): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('BIL.view', $invoice);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject,return'], 'reason' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'string', 'max:100']]);
        $approval = ApprovalRequest::query()->where('subject_type', Invoice::class)->where('subject_id', $invoice->id)->where('status', 'in_review')->latest('id')->firstOrFail();

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'bil.decide.'.$data['key']), 'bil::bil.ui.done_ok');
    }

    /** Hanya invoice terbit; dokumen berbahasa Indonesia (TODO-DEC-06). */
    public function export(Request $request, Invoice $invoice, string $format, AuditLogger $audit)
    {
        Gate::forUser($request->user())->authorize('BIL.export', new SimulatedResource($invoice->scopeAttributes()));
        abort_unless(in_array($invoice->getAttribute('status'), ['issued', 'paid'], true), 404);
        $invoice->load(['project.client', 'lines', 'source']);
        $audit->record('billing.invoice.exported', actor: $request->user(), object: $invoice, critical: true, metadata: ['format' => $format]);
        $name = 'invoice-'.str_replace('/', '-', $invoice->label()).'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($invoice) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['description', 'unit', 'quantity', 'rate', 'amount'], ',', '"', '');

                foreach ($invoice->lines as $line) {
                    fputcsv($out, array_map(fn ($v) => Csv::cell($v), [$line->description, $line->unit, $line->quantity, $line->rate, $line->amount]), ',', '"', '');
                }

                fclose($out);
            }, $name, ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
        }

        $money = fn (int $v) => 'Rp'.number_format($v, 0, ',', '.');
        $text = ['PT SADAWIRA MULTI SOLUSI', 'INVOICE JASA'.($invoice->kind === 'adjustment' ? ' (PENYESUAIAN atas '.$invoice->source?->label().')' : ''), '', 'Nomor   : '.$invoice->label(),
            'Klien   : '.$invoice->project->client->name, 'Proyek  : '.$invoice->project->code.' - '.$invoice->project->name, 'Periode : '.$invoice->period_start->format('d/m/Y').' - '.$invoice->period_end->format('d/m/Y'),
            'Terbit  : '.$invoice->issued_at->timezone(config('hris.business_timezone', 'Asia/Jakarta'))->format('d/m/Y'), ''];

        foreach ($invoice->lines as $line) {
            $text[] = $line->description;
            $text[] = '    '.$line->quantity.' x '.$money($line->rate).' = '.$money($line->amount);
        }

        array_push($text, '', 'TOTAL : '.$money($invoice->total), 'Belum termasuk pajak.');

        return response(SimplePdf::make(implode("\n", $text)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    private function projects($user, string $permission)
    {
        if (! Gate::forUser($user)->allows($permission)) {
            return collect();
        }

        $refs = $this->scope->for($user, $permission);

        return Project::query()->when($refs !== null, fn ($q) => $q->whereIn('id', $refs['project']))->orderBy('code')->get();
    }
}
