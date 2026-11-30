<div>
    <x-nav.settings />

    @if ($feedback)
        <x-ui.alert :variant="$feedback['type'] === 'success' ? 'success' : ($feedback['type'] === 'error' ? 'error' : 'info')" class="mb-4" :reference="$feedback['id']">{{ $feedback['message'] }}</x-ui.alert>
    @endif
    @if ($errors->any())
        <x-ui.alert class="mb-4" :title="__('apr::apr.ui.fix_errors')">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif

    <form wire:submit="save" class="space-y-4">
        <x-ui.card>
            <div class="grid gap-3 md:grid-cols-2">
                <label class="block text-sm font-medium">{{ __('apr::apr.ui.type') }}
                    <select wire:model="transactionType" @disabled($locked) required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft disabled:bg-light sm:text-sm">
                        <option value="">—</option>
                        @foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                    @if ($types->isEmpty())<span class="mt-1 block text-xs font-normal text-muted">{{ __('apr::apr.ui.no_types') }}</span>@endif
                </label>
                <label class="block text-sm font-medium">{{ __('apr::apr.ui.name') }}
                    <input type="text" wire:model="name" maxlength="120" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                </label>
                <label class="block text-sm font-medium">{{ __('apr::apr.ui.scope') }}
                    <select wire:model.live="scopeType" @disabled($locked) class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft disabled:bg-light sm:text-sm">
                        @foreach (['company', 'region', 'unit', 'project', 'site', 'resource'] as $t)<option value="{{ $t }}">{{ __('rbac::rbac.scope.'.$t) }}</option>@endforeach
                    </select>
                </label>
                @if ($scopeType !== 'company')
                    <div class="grid grid-cols-2 gap-3">
                        @if ($scopeType === 'resource')
                            <label class="block text-sm font-medium">{{ __('apr::apr.ui.resource_type') }}
                                <input type="text" wire:model="resourceType" maxlength="40" @disabled($locked) class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft disabled:bg-light sm:text-sm">
                            </label>
                        @endif
                        <label class="block text-sm font-medium">{{ __('apr::apr.ui.scope_ref') }}
                            <input type="number" min="1" wire:model="scopeRef" @disabled($locked) class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft disabled:bg-light sm:text-sm">
                        </label>
                    </div>
                @endif
            </div>
            <label class="mt-3 flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                <input type="checkbox" wire:model="separation" class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
                {{ __('apr::apr.ui.separation') }}
            </label>
        </x-ui.card>

        <x-ui.card :title="__('apr::apr.ui.steps')">
            <p class="mb-3 text-sm text-muted">{{ __('apr::apr.ui.parallel_note') }}</p>
            <div class="space-y-3">
                @foreach ($steps as $i => $step)
                    <div wire:key="step-{{ $i }}" class="grid gap-3 rounded-control bg-surface p-3 md:grid-cols-12">
                        <label class="block text-sm font-medium md:col-span-2">{{ __('apr::apr.ui.position_label') }}
                            <input type="number" min="1" wire:model="steps.{{ $i }}.position" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                        </label>
                        <label class="block text-sm font-medium md:col-span-4">{{ __('apr::apr.ui.name') }}
                            <input type="text" wire:model="steps.{{ $i }}.name" maxlength="120" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                        </label>
                        <label class="block text-sm font-medium md:col-span-3">{{ __('apr::apr.ui.permission') }}
                            <select wire:model="steps.{{ $i }}.permission" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                                <option value="">—</option>
                                @foreach ($permissions as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                            </select>
                        </label>
                        <label class="block text-sm font-medium md:col-span-2">{{ __('apr::apr.ui.fallback') }}
                            <select wire:model="steps.{{ $i }}.fallback_permission" class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                                @foreach ($permissions as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                            </select>
                        </label>
                        <div class="flex items-end md:col-span-1">
                            <x-ui.button type="button" variant="secondary" size="sm" icon="trash" wire:click="removeStep({{ $i }})" :aria-label="__('apr::apr.ui.remove_step')" />
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-3"><x-ui.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addStep">{{ __('apr::apr.ui.add_step') }}</x-ui.button></div>
        </x-ui.card>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" icon="check" wire:loading.attr="disabled">{{ __('apr::apr.ui.save_draft') }}</x-ui.button>
            <x-ui.button :href="route('approvals.workflows')" variant="secondary">{{ __('common.actions.cancel') }}</x-ui.button>
        </div>
    </form>
</div>
