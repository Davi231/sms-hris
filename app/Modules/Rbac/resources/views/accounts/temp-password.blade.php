{{-- Password sementara: tampil SEKALI di respons POST ini (no-store). Tidak disimpan dan tidak dicatat. --}}
<x-layouts.management :title="__('rbac::rbac.ui.temp_password_title')"
                      :breadcrumbs="[['label' => __('rbac::rbac.ui.access')], ['label' => __('rbac::rbac.ui.accounts'), 'href' => route('rbac.accounts')], ['label' => __('rbac::rbac.ui.temp_password_title')]]">
    <x-ui.card class="max-w-2xl">
        <x-ui.alert variant="info" :title="__('rbac::rbac.ui.temp_password_once')">{{ __('rbac::rbac.ui.temp_password_note') }}</x-ui.alert>

        <dl class="mt-4 space-y-3 text-sm">
            <div><dt class="text-muted">{{ __('rbac::rbac.ui.name') }}</dt><dd class="font-semibold">{{ $user->name }} ({{ $user->email }})</dd></div>
            <div>
                <dt class="text-muted">{{ __('rbac::rbac.ui.temp_password') }}</dt>
                <dd class="mt-1 select-all rounded-control bg-light px-4 py-3 font-mono text-xl font-bold tracking-wide tabular-nums" id="temp-password">{{ $password }}</dd>
            </div>
        </dl>

        <p class="mt-4 text-sm text-muted">{{ __('rbac::rbac.ui.temp_password_next') }}</p>
        <x-ui.button :href="route('rbac.accounts')" class="mt-4" icon="arrow-left">{{ __('rbac::rbac.ui.back_to_accounts') }}</x-ui.button>
    </x-ui.card>
</x-layouts.management>
