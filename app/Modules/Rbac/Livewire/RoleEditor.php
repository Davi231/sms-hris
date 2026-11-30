<?php

namespace App\Modules\Rbac\Livewire;

use App\Modules\Rbac\Actions\SaveRoleDraft;
use App\Modules\Rbac\Models\Permission;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleVersion;
use App\Modules\Rbac\PermissionCatalog;
use App\Support\Approval\SelfApprovalException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Editor role (RBAC-001): kisi permission per modul/aksi dan field sensitif. Perubahan selalu menjadi versi Draft. */
#[Layout('components.layouts.management')]
class RoleEditor extends Component
{
    public Role $role;

    /** @var array<string, bool> */
    public array $selected = [];

    /** @var array<string, string> field => '' | view | edit */
    public array $fieldLevels = [];

    public bool $requiresMfa = true;

    public ?string $note = null;

    /** @var array{type: string, message: string, id: ?string}|null */
    public ?array $feedback = null;

    public string $key = '';

    public function boot(): void
    {
        // Berlaku di setiap request Livewire (update tidak melewati middleware can: rute).
        Gate::authorize('RBAC.view');
    }

    public function mount(Role $role): void
    {
        $this->role = $role;
        $this->load();
    }

    public function save(SaveRoleDraft $save): void
    {
        // Kunci memakai '__' sebagai pengganti '.' (titik adalah pemisah jalur wire:model).
        $permissions = array_map(fn ($k) => str_replace('__', '.', $k), array_keys(array_filter($this->selected)));
        $fields = [];
        foreach (array_filter($this->fieldLevels) as $field => $level) {
            $fields[str_replace('__', '.', $field)] = $level;
        }

        try {
            $version = $save->handle(auth()->user(), $this->role, $permissions, $fields, $this->requiresMfa, $this->note);
            $this->feedback = ['type' => 'success', 'message' => __('rbac::rbac.ui.draft_saved', ['version' => $version->version]), 'id' => 'TRX-'.$version->id];
        } catch (AuthorizationException|SelfApprovalException $e) {
            report($e);
            $this->feedback = ['type' => 'error', 'message' => __('rbac::rbac.errors.grant_denied'), 'id' => 'REF-'.Str::upper(Str::random(8))];
        }

        $this->load();
    }

    private function load(): void
    {
        $version = $this->editableVersion();
        $keys = $version?->permissionKeys() ?? [];

        $this->selected = collect($keys)->mapWithKeys(fn ($k) => [str_replace('.', '__', $k) => true])->all();
        $this->fieldLevels = collect(app(PermissionCatalog::class)->fields())->mapWithKeys(fn ($label, $field) => [str_replace('.', '__', $field) => $version?->fields->firstWhere('field_key', $field)?->level ?? ''])->all();
        $this->requiresMfa = (bool) ($version?->requires_mfa ?? $this->role->requires_mfa);
        $this->note = $version?->note;
        $this->key = (string) Str::uuid();
    }

    /** Versi yang ditampilkan: draft/reviewed terakhir, jika tidak ada versi aktif. */
    private function editableVersion(): ?RoleVersion
    {
        return RoleVersion::query()->with(['permissions', 'fields'])->where('role_id', $this->role->id)->orderByDesc('version')->first();
    }

    public function render()
    {
        return view('rbac::livewire.role-editor', [
            'versions' => RoleVersion::query()->where('role_id', $this->role->id)->orderByDesc('version')->get(),
            'modules' => Permission::query()->orderBy('module')->orderBy('action')->get()->groupBy('module'),
            'fieldCatalog' => app(PermissionCatalog::class)->fields(),
            'canEdit' => Gate::allows('RBAC.update'),
        ])->layout('components.layouts.management', ['title' => $this->role->name, 'breadcrumbs' => [
            ['label' => __('rbac::rbac.ui.access'), 'href' => route('rbac.roles')],
            ['label' => __('rbac::rbac.ui.roles'), 'href' => route('rbac.roles')],
            ['label' => $this->role->name],
        ]]);
    }
}
