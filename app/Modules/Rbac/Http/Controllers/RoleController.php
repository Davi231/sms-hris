<?php

namespace App\Modules\Rbac\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rbac\Actions\ActivateRoleVersion;
use App\Modules\Rbac\Actions\CreateRole;
use App\Modules\Rbac\Actions\ReviewRoleVersion;
use App\Modules\Rbac\Actions\RevokeRole;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Models\RoleVersion;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RoleController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $sort = in_array($request->query('sort'), ['name', 'status'], true) ? $request->query('sort') : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $roles = Role::query()->with('versions')->get()->map(function (Role $role) {
            $latest = $role->versions->sortByDesc('version')->first();

            return [
                'id' => $role->id, 'key' => $role->key, 'name' => $role->name, 'mfa' => $role->requires_mfa,
                'status' => $role->revoked_at ? 'revoked' : ($role->current_version_id ? 'active' : ($latest?->status ?? 'draft')),
                'version' => $role->versions->firstWhere('id', $role->current_version_id)?->version ?? $latest?->version,
                'holders' => RoleAssignment::where('role_id', $role->id)->where('status', 'active')->count(),
            ];
        })
            ->when($search !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['name'].' '.$r['key']), mb_strtolower($search))))
            ->when($status !== '', fn ($c) => $c->where('status', $status))
            ->sortBy($sort, SORT_NATURAL | SORT_FLAG_CASE, $direction === 'desc')->values();

        $page = max(1, (int) $request->query('page', 1));
        $rows = (new LengthAwarePaginator($roles->forPage($page, 10)->values(), $roles->count(), 10, $page, ['path' => $request->url()]))->appends($request->query());

        return view('rbac::roles.index', compact('rows', 'search', 'status', 'sort', 'direction'));
    }

    public function store(Request $request, CreateRole $create): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60'], 'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'], 'requires_mfa' => ['sometimes', 'boolean'],
        ]);

        $role = null;

        return $this->act(function () use ($create, $request, $data, &$role) {
            return $role = $create->handle($request->user(), $data['key'], $data['name'], $data['description'] ?? null, $request->boolean('requires_mfa'), null, [], []);
        }, 'rbac::rbac.ui.role_created')->setTargetUrl($role ? route('rbac.roles.show', $role) : route('rbac.roles'));
    }

    public function review(Request $request, Role $role, RoleVersion $version, ReviewRoleVersion $review): RedirectResponse
    {
        abort_unless($version->role_id === $role->id, 404);

        return $this->act(fn () => $review->handle($request->user(), $version, (string) $request->input('key')), 'rbac::rbac.ui.version_reviewed');
    }

    public function activate(Request $request, Role $role, RoleVersion $version, ActivateRoleVersion $activate): RedirectResponse
    {
        abort_unless($version->role_id === $role->id, 404);

        return $this->act(fn () => $activate->handle($request->user(), $version, (string) $request->input('key')), 'rbac::rbac.ui.version_activated');
    }

    public function revoke(Request $request, Role $role, RevokeRole $revoke): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->act(fn () => $revoke->handle($request->user(), $role, $data['reason'], (string) $request->input('key')), 'rbac::rbac.ui.role_revoked');
    }
}
