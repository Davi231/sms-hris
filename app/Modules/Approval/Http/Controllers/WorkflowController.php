<?php

namespace App\Modules\Approval\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Approval\Actions\ActivateWorkflow;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** APR-001 (daftar + aktivasi). Pengeditan draf ada di komponen Livewire WorkflowEditor. */
class WorkflowController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, ApprovalTypes $types)
    {
        $type = (string) $request->query('type', '');

        $rows = ApprovalWorkflow::query()->with('steps')->when($type !== '', fn ($q) => $q->where('transaction_type', $type))
            ->orderBy('transaction_type')->orderBy('scope_key')->orderByDesc('version')->paginate(15)->withPath($request->url())->appends($request->query());

        return view('apr::workflows.index', ['rows' => $rows, 'type' => $type, 'types' => collect($types->all())->mapWithKeys(fn ($t) => [$t => $types->label($t)])]);
    }

    public function activate(Request $request, ApprovalWorkflow $workflow, ActivateWorkflow $activate): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'effective_from' => ['nullable', 'date']]);

        return $this->act(fn () => $activate->handle($request->user(), $workflow, $data['effective_from'] ?? null, 'apr.activate.'.$data['key']), 'apr::apr.ui.activated_ok');
    }
}
