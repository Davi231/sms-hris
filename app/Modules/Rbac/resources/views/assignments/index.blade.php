@php
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Facades\Blade;
    use Illuminate\Support\Str;
    use App\Modules\Rbac\Actions\EffectivePermissionPreview;
    use App\Support\Scope\ScopeType;

    $tone = ['active' => 'approved', 'pending_approval' => 'pending', 'rejected' => 'rejected', 'revoked' => 'rejected'];
    $scopeText = fn ($row) => $row->scopes->map(fn ($s) => EffectivePermissionPreview::scopeLabel(['type' => ScopeType::from($s->scope_type), 'resource_type' => $s->resource_type, 'ref' => $s->scope_ref]))->implode(', ');

    $columns = [
        ['key' => 'user', 'label' => __('rbac::rbac.ui.user'), 'render' => fn ($r) => new HtmlString('<span class="font-semibold">'.e($r->user->name).'</span><span class="block text-xs text-muted">'.e($r->user->email).'</span>')],
        ['key' => 'role', 'label' => __('rbac::rbac.ui.role'), 'render' => fn ($r) => $r->role->name],
        ['key' => 'scope', 'label' => __('rbac::rbac.ui.scope'), 'render' => fn ($r) => $scopeText($r)],
        ['key' => 'period', 'label' => __('rbac::rbac.ui.period'), 'render' => fn ($r) => $r->effective_from->toDateString().' – '.($r->effective_to?->toDateString() ?? '∞')],
        ['key' => 'status', 'label' => __('rbac::rbac.ui.status'), 'render' => fn ($r) => new HtmlString(Blade::render('<x-ui.status-chip :status="$s" :label="$l" />', ['s' => $tone[$r->status], 'l' => __('rbac::rbac.assignment_status.'.$r->status)]))],
        ['key' => 'actions', 'label' => __('rbac::rbac.ui.actions'), 'render' => fn ($r) => in_array($r->status, ['active', 'pending_approval'], true) && \App\Support\Scope\Access::allows('RBAC.revoke')
            ? new HtmlString(Blade::render(<<<'BLADE'
                <x-ui.modal-confirm :id="'revoke-'.$id" :name="$name" :impact="$impact" :title="$title" :confirm-label="$label" :action="$action" :fields="['key' => $key]">
                    <x-slot:trigger><x-ui.button variant="secondary" size="sm" icon="no-symbol">{{ $label }}</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
                BLADE, [
                'id' => $r->id, 'name' => $r->user->name.' — '.$r->role->name,
                'impact' => __('rbac::rbac.ui.revoke_assignment_impact'), 'title' => __('rbac::rbac.ui.revoke_assignment_title'),
                'label' => __('rbac::rbac.ui.revoke'), 'action' => route('rbac.assignments.revoke', $r), 'key' => (string) Str::uuid(),
            ]))
            : null],
    ];
@endphp

<x-layouts.management :title="__('rbac::rbac.ui.access')" :description="__('rbac::rbac.ui.access_description')"
                      :breadcrumbs="[['label' => __('rbac::rbac.ui.access')], ['label' => __('rbac::rbac.ui.assignments')]]">
    @include('rbac::partials.nav')
    @include('rbac::partials.feedback')

    @if ($pending->isNotEmpty())
        <x-ui.card class="mb-6" :title="__('rbac::rbac.ui.pending_approvals')">
            <ul class="divide-y divide-line">
                @foreach ($pending as $row)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $row->user->name }} — {{ $row->role->name }}</p>
                            <p class="text-muted">{{ $scopeText($row) }} · {{ __('rbac::rbac.ui.requested_by', ['id' => $row->granted_by]) }}</p>
                        </div>
                        @access('RBAC.approve')
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('rbac.assignments.approve', $row) }}">@csrf
                                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                                    <x-ui.button type="submit" size="sm" icon="check">{{ __('rbac::rbac.ui.approve') }}</x-ui.button>
                                </form>
                                <x-ui.modal-confirm :id="'reject-'.$row->id" :name="$row->user->name.' — '.$row->role->name" :impact="__('rbac::rbac.ui.reject_impact')" :title="__('rbac::rbac.ui.reject_title')"
                                                    :confirm-label="__('rbac::rbac.ui.reject')" :action="route('rbac.assignments.reject', $row)" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button variant="secondary" size="sm" icon="x-mark">{{ __('rbac::rbac.ui.reject') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            </div>
                        @endaccess
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    <x-ui.data-table :caption="__('rbac::rbac.ui.assignments')" :columns="$columns" :rows="$rows" :search="$search" :active-filters="$status !== '' ? 1 : 0">
        <x-slot:filters>
            <div class="w-48">
                <x-ui.select name="status" :label="__('rbac::rbac.ui.status')" :placeholder="__('rbac::rbac.ui.all_statuses')">
                    @foreach (['active', 'pending_approval', 'rejected', 'revoked'] as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ __('rbac::rbac.assignment_status.'.$s) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        </x-slot:filters>
    </x-ui.data-table>

    @access('RBAC.assign')
        <x-ui.card class="mt-6" :title="__('rbac::rbac.ui.assign_role')">
            <livewire:rbac.assignment-form />
        </x-ui.card>
    @endaccess
</x-layouts.management>
