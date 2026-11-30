@php
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Facades\Blade;

    $tone = ['draft' => 'new', 'reviewed' => 'pending', 'active' => 'approved', 'revoked' => 'rejected'];
    $columns = [
        ['key' => 'name', 'label' => __('rbac::rbac.ui.role_name'), 'sortable' => true, 'render' => fn ($r) => new HtmlString('<a class="inline-flex min-h-11 items-center font-semibold text-royal underline-offset-2 hover:underline sm:min-h-0" href="'.e(route('rbac.roles.show', $r['id'])).'">'.e($r['name']).'</a><span class="block text-xs text-muted">'.e($r['key']).'</span>')],
        ['key' => 'status', 'label' => __('rbac::rbac.ui.status'), 'sortable' => true, 'render' => fn ($r) => new HtmlString(Blade::render('<x-ui.status-chip :status="$s" :label="$l" />', ['s' => $tone[$r['status']], 'l' => __('rbac::rbac.role_status.'.$r['status'])]))],
        ['key' => 'version', 'label' => __('rbac::rbac.ui.version'), 'render' => fn ($r) => $r['version'] ? 'v'.$r['version'] : null],
        ['key' => 'mfa', 'label' => __('rbac::rbac.ui.mfa_required'), 'render' => fn ($r) => __($r['mfa'] ? 'rbac::rbac.ui.yes' : 'rbac::rbac.ui.no')],
        ['key' => 'holders', 'label' => __('rbac::rbac.ui.holders'), 'render' => fn ($r) => (string) $r['holders']],
    ];
@endphp

<x-layouts.management :title="__('rbac::rbac.ui.access')" :description="__('rbac::rbac.ui.access_description')"
                      :breadcrumbs="[['label' => __('rbac::rbac.ui.access')], ['label' => __('rbac::rbac.ui.roles')]]">
    @include('rbac::partials.nav')
    @include('rbac::partials.feedback')

    <x-ui.data-table :caption="__('rbac::rbac.ui.roles')" :columns="$columns" :rows="$rows" :search="$search" :sort="$sort" :direction="$direction" :active-filters="$status !== '' ? 1 : 0">
        <x-slot:filters>
            <div class="w-44">
                <x-ui.select name="status" :label="__('rbac::rbac.ui.status')" :placeholder="__('rbac::rbac.ui.all_statuses')">
                    @foreach (['draft', 'reviewed', 'active', 'revoked'] as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ __('rbac::rbac.role_status.'.$s) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        </x-slot:filters>
    </x-ui.data-table>

    @access('RBAC.create')
        <x-ui.card class="mt-6" :title="__('rbac::rbac.ui.create_role')">
            <form method="POST" action="{{ route('rbac.roles.store') }}" class="grid gap-4 md:grid-cols-2">
                @csrf
                <x-ui.input name="name" :label="__('rbac::rbac.ui.role_name')" :required="true" />
                <x-ui.input name="key" :label="__('rbac::rbac.ui.role_key')" :hint="__('rbac::rbac.ui.role_key_hint')" :required="true" />
                <div class="md:col-span-2"><x-ui.input name="description" :label="__('rbac::rbac.ui.role_desc')" /></div>
                <x-ui.toggle name="requires_mfa" :label="__('rbac::rbac.ui.requires_mfa')" :checked="true" />
                <div class="md:col-span-2"><x-ui.button type="submit" icon="plus">{{ __('rbac::rbac.ui.create_role') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @endaccess
</x-layouts.management>
