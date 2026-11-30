<?php

namespace App\Modules\Rbac\Livewire;

use App\Models\User;
use App\Modules\Rbac\Actions\AssignRole;
use App\Modules\Rbac\Models\Role;
use App\Support\Approval\SelfApprovalException;
use App\Support\Scope\ScopeType;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;

/** Formulir penugasan role (RBAC-002): satu atau lebih scope per penugasan, tanggal efektif, alasan. */
class AssignmentForm extends Component
{
    public string $email = '';

    public ?int $roleId = null;

    /** @var list<array{type: string, resource_type: string, ref: string}> */
    public array $scopes = [['type' => 'company', 'resource_type' => '', 'ref' => '']];

    public string $from = '';

    public ?string $to = null;

    public string $reason = '';

    public string $key = '';

    /** @var array{type: string, message: string, id: ?string}|null */
    public ?array $feedback = null;

    public function boot(): void
    {
        Gate::authorize('RBAC.view');
    }

    public function mount(): void
    {
        $this->from = BusinessDate::today();
        $this->key = (string) Str::uuid();
    }

    public function addScope(): void
    {
        $this->scopes[] = ['type' => 'site', 'resource_type' => '', 'ref' => ''];
    }

    public function removeScope(int $index): void
    {
        unset($this->scopes[$index]);
        $this->scopes = array_values($this->scopes);
    }

    public function assign(AssignRole $assign): void
    {
        $this->validate([
            'email' => ['required', 'email'], 'roleId' => ['required', 'integer'], 'from' => ['required', 'date'],
            'to' => ['nullable', 'date'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], attributes: ['email' => __('rbac::rbac.ui.user_email'), 'roleId' => __('rbac::rbac.ui.role'), 'from' => __('rbac::rbac.ui.effective_from'), 'to' => __('rbac::rbac.ui.effective_to'), 'reason' => __('rbac::rbac.ui.reason')]);

        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($this->email)])->first();
        $role = $this->roleId ? Role::find($this->roleId) : null;

        if ($user === null || $role === null) {
            $this->addError('email', __('rbac::rbac.ui.user_or_role_not_found'));

            return;
        }

        try {
            $assignment = $assign->handle(auth()->user(), $user, $role, $this->scopes, $this->from, $this->to ?: null, $this->reason, $this->key);
            $this->feedback = $assignment === null
                ? ['type' => 'info', 'message' => __('rbac::rbac.ui.duplicate_submit'), 'id' => null]
                : ['type' => 'success', 'message' => __($assignment->status === 'pending_approval' ? 'rbac::rbac.ui.assignment_pending' : 'rbac::rbac.ui.assignment_created'), 'id' => 'TRX-'.$assignment->id];
            $this->reset('email', 'roleId', 'reason', 'to');
            $this->scopes = [['type' => 'company', 'resource_type' => '', 'ref' => '']];
            $this->key = (string) Str::uuid();
            $this->dispatch('assignment-created');
        } catch (AuthorizationException|SelfApprovalException $e) {
            report($e);
            $this->feedback = ['type' => 'error', 'message' => __('rbac::rbac.errors.grant_denied'), 'id' => 'REF-'.Str::upper(Str::random(8))];
        }
    }

    public function render()
    {
        return view('rbac::livewire.assignment-form', [
            'roles' => Role::query()->whereNull('revoked_at')->whereNotNull('current_version_id')->orderBy('name')->get(),
            'scopeTypes' => ScopeType::cases(),
        ]);
    }
}
