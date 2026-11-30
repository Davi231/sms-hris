<?php

namespace App\Modules\Rbac\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Actions\ActivateUser;
use App\Modules\Auth\Actions\CreateUser;
use App\Modules\Auth\Actions\DeactivateUser;
use App\Modules\Auth\Actions\ResetUserPassword;
use App\Support\Approval\SelfApprovalException;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Akun pengguna dalam konteks akses: buat, nonaktifkan, aktifkan, reset password (login sederhana, hanya Active/Inactive).
 * Password sementara dikembalikan LANGSUNG di respons POST (halaman no-store), tidak lewat flash session karena sesi
 * tersimpan di database; tidak disimpan, tidak dicatat.
 */
class AccountController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $rows = User::query()->orderBy('name')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%")))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->paginate(10)->withPath($request->url())->appends($request->query());

        return view('rbac::accounts.index', compact('rows', 'search', 'status'));
    }

    public function store(Request $request, CreateUser $create)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190'],
            'username' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'], 'key' => ['required', 'string', 'max:64'],
        ]);

        return $this->showTemporaryPassword(
            fn () => $create->handle($request->user(), $data['name'], $data['email'], $data['username'] ?? null, app()->getLocale(), $data['key']),
            fn ($result) => ['user' => $result['user'], 'password' => $result['password']],
        );
    }

    public function reset(Request $request, User $user, ResetUserPassword $reset)
    {
        $key = (string) $request->input('key');

        return $this->showTemporaryPassword(
            fn () => ($password = $reset->handle($request->user(), $user, $key)) === null ? null : ['user' => $user, 'password' => $password],
            fn ($result) => $result,
        );
    }

    public function deactivate(Request $request, User $user, DeactivateUser $deactivate): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        return $this->act(fn () => $deactivate->handle($request->user(), $user, $data['reason'], (string) $request->input('key')), 'rbac::rbac.ui.account_deactivated');
    }

    public function activate(Request $request, User $user, ActivateUser $activate): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        return $this->act(fn () => $activate->handle($request->user(), $user, $data['reason'], (string) $request->input('key')), 'rbac::rbac.ui.account_activated');
    }

    /** Menampilkan password sementara sekali. Kunci yang sudah dipakai: tidak ditampilkan lagi. */
    private function showTemporaryPassword(\Closure $run, \Closure $present)
    {
        try {
            $result = $run();
        } catch (AuthorizationException|SelfApprovalException $e) {
            report($e);

            return back()->with('feedback', ['type' => 'error', 'message' => __('rbac::rbac.errors.grant_denied'), 'id' => 'REF-'.Str::upper(Str::random(8))]);
        }

        if ($result === null) {
            return back()->with('feedback', ['type' => 'info', 'message' => __('rbac::rbac.ui.temp_password_gone'), 'id' => null]);
        }

        return response()->view('rbac::accounts.temp-password', $present($result));
    }
}
