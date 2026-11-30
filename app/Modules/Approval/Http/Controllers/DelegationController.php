<?php

namespace App\Modules\Approval\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Approval\Actions\CreateDelegation;
use App\Modules\Approval\Actions\RevokeDelegation;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** APR-004: delegasi atas nama SENDIRI. Daftar dibatasi pemberi = pengguna login; delegasi orang lain = 404. */
class DelegationController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request, ApprovalTypes $types)
    {
        $user = $request->user();

        return view('apr::delegations.index', [
            'mine' => ApprovalDelegation::query()->with('delegate')->where('delegator_id', $user->id)->latest('id')->limit(50)->get(),
            'received' => ApprovalDelegation::query()->with('delegator')->where('delegate_id', $user->id)->where('status', 'active')->latest('id')->limit(50)->get(),
            'types' => collect($types->all())->mapWithKeys(fn ($t) => [$t => $types->label($t)]),
        ]);
    }

    public function store(Request $request, CreateDelegation $create): RedirectResponse
    {
        $data = $request->validate([
            'delegate_email' => ['required', 'string', 'max:190'], 'transaction_types' => ['required', 'array', 'min:1'], 'transaction_types.*' => ['string', 'max:60'],
            'effective_from' => ['required', 'date'], 'effective_to' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:255'], 'key' => ['required', 'string', 'max:100'],
        ]);

        $delegate = User::query()->where('email', $data['delegate_email'])->first()
            ?? throw ValidationException::withMessages(['delegate_email' => __('apr::apr.ui.delegate_not_found')]);

        return $this->act(fn () => $create->handle($request->user(), $delegate, $data['transaction_types'], $data['effective_from'], $data['effective_to'], $data['reason'] ?? null, 'apr.delegation.'.$data['key']),
            'apr::apr.ui.delegation_created');
    }

    public function revoke(Request $request, ApprovalDelegation $delegation, RevokeDelegation $revoke): RedirectResponse
    {
        abort_unless($delegation->delegator_id === $request->user()->id, 404);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);

        return $this->act(fn () => $revoke->handle($request->user(), $delegation, 'apr.delegation.revoke.'.$data['key']), 'apr::apr.ui.delegation_revoked');
    }
}
