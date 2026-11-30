<?php

namespace App\Modules\Rbac\Livewire;

use App\Models\User;
use App\Modules\Rbac\Actions\EffectivePermissionPreview;
use App\Modules\Rbac\Models\Permission;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Preview effective permission (UI-RBAC-01): hak berlaku per penugasan pada tanggal tertentu + simulasi akses. */
#[Layout('components.layouts.management')]
class PermissionPreview extends Component
{
    public string $email = '';

    public string $date = '';

    public string $permission = '';

    public string $site = '';

    public string $project = '';

    public string $owner = '';

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    /** @var array{allowed: bool, reason: ?string, assignment_id: ?int}|null */
    public ?array $answer = null;

    public bool $forbidden = false;

    public function boot(): void
    {
        Gate::authorize('RBAC.preview');
    }

    public function mount(): void
    {
        $this->date = BusinessDate::today();
    }

    public function preview(EffectivePermissionPreview $preview): void
    {
        $this->validate(['email' => ['required', 'email'], 'date' => ['required', 'date']]);
        $this->answer = null;

        $target = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($this->email)])->first();

        if ($target === null) {
            $this->result = null;
            $this->addError('email', __('rbac::rbac.ui.user_or_role_not_found'));

            return;
        }

        try {
            $this->result = $preview->handle(auth()->user(), $target, Carbon::parse($this->date));
        } catch (AuthorizationException) {
            $this->forbidden = true;
        }
    }

    public function simulate(EffectivePermissionPreview $preview): void
    {
        $this->preview($preview);

        if ($this->result === null || $this->permission === '') {
            return;
        }

        $target = User::find($this->result['user']['id']);
        $attributes = array_filter(['site' => $this->site, 'project' => $this->project, 'owner_user_id' => $this->owner], fn ($v) => $v !== '');

        $this->answer = $preview->check(auth()->user(), $target, $this->permission, $attributes, Carbon::parse($this->date));
    }

    public function render()
    {
        return view('rbac::livewire.permission-preview', ['permissions' => Permission::query()->orderBy('key')->pluck('key')])
            ->layout('components.layouts.management', ['title' => __('rbac::rbac.ui.preview'), 'breadcrumbs' => [
                ['label' => __('rbac::rbac.ui.access'), 'href' => route('rbac.roles')],
                ['label' => __('rbac::rbac.ui.preview')],
            ]]);
    }
}
