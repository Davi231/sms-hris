<?php

namespace App\Modules\Rbac\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rbac\Actions\ApproveAssignment;
use App\Modules\Rbac\Actions\RejectAssignment;
use App\Modules\Rbac\Actions\RevokeAssignment;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $query = RoleAssignment::query()->with(['user', 'role', 'scopes'])->latest('id')
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->when($status !== '', fn ($q) => $q->where('status', $status));

        $rows = $query->paginate(10)->withPath($request->url())->appends($request->query());
        $pending = RoleAssignment::query()->with(['user', 'role', 'scopes'])->where('status', 'pending_approval')->latest('id')->get();

        return view('rbac::assignments.index', compact('rows', 'pending', 'search', 'status'));
    }

    public function approve(Request $request, RoleAssignment $assignment, ApproveAssignment $approve): RedirectResponse
    {
        return $this->act(fn () => $approve->handle($request->user(), $assignment, (string) $request->input('key')), 'rbac::rbac.ui.assignment_approved');
    }

    public function reject(Request $request, RoleAssignment $assignment, RejectAssignment $reject): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->act(fn () => $reject->handle($request->user(), $assignment, $data['reason'], (string) $request->input('key')), 'rbac::rbac.ui.assignment_rejected');
    }

    public function revoke(Request $request, RoleAssignment $assignment, RevokeAssignment $revoke): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->act(fn () => $revoke->handle($request->user(), $assignment, $data['reason'], (string) $request->input('key')), 'rbac::rbac.ui.assignment_revoked');
    }
}
