<form wire:submit="assign" class="space-y-4" novalidate>
    @if ($feedback)
        <x-ui.alert :variant="$feedback['type'] === 'success' ? 'success' : ($feedback['type'] === 'error' ? 'error' : 'info')" :reference="$feedback['id']">{{ $feedback['message'] }}</x-ui.alert>
    @endif
    @if ($errors->any())
        <x-ui.alert :title="__('rbac::rbac.ui.fix_errors')"><ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></x-ui.alert>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <x-ui.input name="email" type="email" wire:model="email" :label="__('rbac::rbac.ui.user_email')" icon="envelope" :required="true" :error="false" />
        <div>
            <label for="roleId" class="mb-1.5 block text-sm font-medium">{{ __('rbac::rbac.ui.role') }} <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="roleId" wire:model="roleId" class="min-h-11 w-full rounded-control border border-field bg-white px-3.5 text-base shadow-soft sm:text-sm">
                <option value="">{{ __('rbac::rbac.ui.choose_role') }}</option>
                @foreach ($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach
            </select>
            @if ($roles->isEmpty())<p class="mt-1.5 text-sm text-muted">{{ __('rbac::rbac.ui.no_live_roles') }}</p>@endif
        </div>
        <x-ui.input name="from" type="date" wire:model="from" :label="__('rbac::rbac.ui.effective_from')" :required="true" :error="false" />
        <x-ui.input name="to" type="date" wire:model="to" :label="__('rbac::rbac.ui.effective_to')" :hint="__('rbac::rbac.ui.effective_to_hint')" :error="false" />
    </div>

    <fieldset class="rounded-control bg-surface p-3">
        <legend class="px-1 text-sm font-semibold">{{ __('rbac::rbac.ui.scope') }}</legend>
        <p class="mb-2 text-sm text-muted">{{ __('rbac::rbac.ui.scope_note') }}</p>
        @foreach ($scopes as $i => $scope)
            <div class="mb-2 flex flex-wrap items-end gap-2" wire:key="scope-{{ $i }}">
                <label class="block text-sm font-medium">{{ __('rbac::rbac.ui.scope_type') }}
                    <select wire:model.live="scopes.{{ $i }}.type" class="mt-1 block min-h-11 w-44 rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                        @foreach ($scopeTypes as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                    </select>
                </label>
                @if (($scope['type'] ?? '') === 'resource')
                    <label class="block text-sm font-medium">{{ __('rbac::rbac.ui.resource_type') }}
                        <input type="text" wire:model="scopes.{{ $i }}.resource_type" placeholder="vacancy" class="mt-1 block min-h-11 w-36 rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                    </label>
                @endif
                @if (in_array($scope['type'] ?? '', ['unit', 'region', 'project', 'site', 'resource'], true))
                    <label class="block text-sm font-medium">{{ __('rbac::rbac.ui.scope_ref') }}
                        <input type="number" min="1" wire:model="scopes.{{ $i }}.ref" class="mt-1 block min-h-11 w-28 rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                    </label>
                @endif
                @if (count($scopes) > 1)
                    <x-ui.button variant="secondary" size="sm" icon="x-mark" wire:click="removeScope({{ $i }})" :aria-label="__('rbac::rbac.ui.remove_scope')">{{ __('rbac::rbac.ui.remove_scope') }}</x-ui.button>
                @endif
            </div>
        @endforeach
        <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="addScope">{{ __('rbac::rbac.ui.add_scope') }}</x-ui.button>
    </fieldset>

    <x-ui.input name="reason" wire:model="reason" :label="__('rbac::rbac.ui.reason')" :required="true" :error="false" />

    <x-ui.button type="submit" icon="user-plus">
        {{ __('rbac::rbac.ui.assign') }}
        <span wire:loading wire:target="assign" class="sr-only">{{ __('common.ui.loading') }}</span>
    </x-ui.button>
</form>
