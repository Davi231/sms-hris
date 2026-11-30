@php
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Facades\Blade;
    use Illuminate\Support\Str;
    use App\Modules\Auth\Enums\UserStatus;
    use App\Support\Scope\Access;

    $tone = ['active' => 'approved', 'inactive' => 'rejected'];
    $modal = fn ($user, $action, $icon, $variant, $reason = true) => Blade::render(<<<'BLADE'
        <x-ui.modal-confirm :id="$action.'-'.$id" :name="$name" :impact="$impact" :title="$title" :confirm-label="$label" :action="$url" :reason="$reason" :fields="['key' => $key]">
            <x-slot:trigger><x-ui.button :variant="$variant" size="sm" :icon="$icon">{{ $label }}</x-ui.button></x-slot:trigger>
        </x-ui.modal-confirm>
        BLADE, [
        'id' => $user->id, 'action' => $action, 'name' => $user->name.' ('.$user->email.')', 'icon' => $icon, 'variant' => $variant, 'reason' => $reason,
        'impact' => __('rbac::rbac.ui.account_impact.'.$action), 'title' => __('rbac::rbac.ui.account_title.'.$action), 'label' => __('rbac::rbac.ui.account_action.'.$action),
        'url' => route('rbac.accounts.'.($action === 'reset' ? 'reset' : $action), $user), 'key' => (string) Str::uuid(),
    ]);

    $columns = [
        ['key' => 'name', 'label' => __('rbac::rbac.ui.name'), 'render' => fn ($u) => new HtmlString('<span class="font-semibold">'.e($u->name).'</span><span class="block text-xs text-muted">'.e($u->email).($u->username ? ' · '.e($u->username) : '').'</span>')],
        ['key' => 'type', 'label' => __('rbac::rbac.ui.account_type'), 'render' => fn ($u) => $u->account_type->label()],
        ['key' => 'status', 'label' => __('rbac::rbac.ui.status'), 'render' => fn ($u) => new HtmlString(Blade::render('<x-ui.status-chip :status="$s" :label="$l" />', ['s' => $tone[$u->status->value], 'l' => $u->status->label()]))],
        ['key' => 'actions', 'label' => __('rbac::rbac.ui.actions'), 'render' => fn ($u) => new HtmlString(
            '<div class="flex flex-wrap gap-2">'
            .($u->status === UserStatus::Active && Access::allows('AUTH.deactivate', $u) ? $modal($u, 'deactivate', 'pause-circle', 'secondary') : '')
            .($u->status === UserStatus::Inactive && Access::allows('AUTH.activate', $u) ? $modal($u, 'activate', 'play-circle', 'secondary') : '')
            .($u->status === UserStatus::Active && Access::allows('AUTH.reset_password', $u) ? $modal($u, 'reset', 'key', 'secondary', false) : '')
            .'</div>'
        )],
    ];
@endphp

<x-layouts.management :title="__('rbac::rbac.ui.access')" :description="__('rbac::rbac.ui.access_description')"
                      :breadcrumbs="[['label' => __('rbac::rbac.ui.access')], ['label' => __('rbac::rbac.ui.accounts')]]">
    @include('rbac::partials.nav')
    @include('rbac::partials.feedback')

    <x-ui.data-table :caption="__('rbac::rbac.ui.accounts')" :columns="$columns" :rows="$rows" :search="$search" :active-filters="$status !== '' ? 1 : 0">
        <x-slot:filters>
            <div class="w-44">
                <x-ui.select name="status" :label="__('rbac::rbac.ui.status')" :placeholder="__('rbac::rbac.ui.all_statuses')">
                    @foreach (UserStatus::cases() as $s)
                        <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        </x-slot:filters>
    </x-ui.data-table>

    @access('AUTH.create')
        <x-ui.card class="mt-6" :title="__('rbac::rbac.ui.create_account')">
            <p class="mb-3 text-sm text-muted">{{ __('rbac::rbac.ui.create_account_note') }}</p>
            <form method="POST" action="{{ route('rbac.accounts.store') }}" class="grid gap-4 md:grid-cols-3">
                @csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="name" :label="__('rbac::rbac.ui.name')" :required="true" />
                <x-ui.input name="email" type="email" :label="__('rbac::rbac.ui.email')" icon="envelope" :required="true" />
                <x-ui.input name="username" :label="__('rbac::rbac.ui.username')" :hint="__('rbac::rbac.ui.username_hint')" />
                <div class="md:col-span-3"><x-ui.button type="submit" icon="user-plus">{{ __('rbac::rbac.ui.create_account') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @endaccess
</x-layouts.management>
