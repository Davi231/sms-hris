<?php

namespace App\Modules\Approval\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Approval\RequestAccess;
use App\Modules\Approval\TaskInbox;
use App\Support\Approval\ApprovalEngine;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Scope\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * APR-002/003: tugas saya, pengajuan saya, histori (APR.history), detail dan keputusan. Tidak ada `can:` di rute karena
 * otorisasinya per OBJEK (pemohon / pemegang tugas / peserta / APR.history dalam scope); selain itu 404 (guard: whitelist approvals.*).
 */
class ApprovalController extends Controller
{
    use RespondsWithFeedback;

    public function __construct(private readonly RequestAccess $access) {}

    public function index(Request $request, TaskInbox $inbox)
    {
        $user = $request->user();
        $canHistory = Access::allows('APR.history');
        $tab = in_array($request->query('tab'), ['mine', 'history'], true) ? $request->query('tab') : 'tasks';
        $tab = $tab === 'history' && ! $canHistory ? 'tasks' : $tab;

        $rows = match ($tab) {
            'mine' => ApprovalRequest::query()->with('requester')->where('requester_id', $user->id)->latest('id')->limit(100)->get()
                ->map(fn ($r) => ['request' => $r, 'step' => null, 'via' => null]),
            'history' => ApprovalRequest::query()->with('requester')->latest('id')->limit(300)->get()
                ->filter(fn ($r) => $this->access->canSeeHistory($user, $r))->take(50)->values()->map(fn ($r) => ['request' => $r, 'step' => null, 'via' => null]),
            default => $inbox->tasksFor($user),
        };

        return view('apr::requests.index', ['rows' => $rows, 'tab' => $tab, 'canHistory' => $canHistory]);
    }

    public function show(Request $request, ApprovalRequest $approval)
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $approval), 404);

        $approval->load(['requester', 'decisions']);

        return view('apr::requests.show', [
            'approval' => $approval,
            'task' => $this->access->task($user, $approval),
            'canCancel' => $this->access->canCancel($user, $approval),
            'actors' => User::query()->whereIn('id', $approval->decisions->flatMap(fn ($d) => [$d->actor_id, $d->on_behalf_of])->filter()->unique())->pluck('name', 'id'),
        ]);
    }

    public function decide(Request $request, ApprovalRequest $approval, ApprovalEngine $engine): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $approval), 404);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject,return'], 'reason' => ['nullable', 'string', 'max:1000'],
            'key' => ['required', 'string', 'max:100'], 'version' => ['nullable', 'integer'],
        ]);

        return $this->act(fn () => $engine->decide($approval, $request->user(), $data['decision'], $data['reason'] ?? null, 'apr.decide.'.$data['key'], isset($data['version']) ? (int) $data['version'] : null),
            'apr::apr.ui.decided_ok', route('approvals.show', $approval->public_id));
    }

    public function cancel(Request $request, ApprovalRequest $approval, ApprovalEngine $engine): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $approval), 404);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $engine->cancel($approval, $request->user(), $data['reason'], 'apr.cancel.'.$data['key']), 'apr::apr.ui.cancelled_ok', route('approvals.show', $approval->public_id));
    }
}
