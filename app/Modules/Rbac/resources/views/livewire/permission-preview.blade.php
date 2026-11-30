<div>
    @include('rbac::partials.nav')

    <x-ui.card :title="__('rbac::rbac.ui.preview_title')">
        <p class="mb-4 text-sm text-muted">{{ __('rbac::rbac.ui.preview_note') }}</p>
        <form wire:submit="preview" class="grid gap-4 md:grid-cols-3" novalidate>
            <x-ui.input name="email" type="email" wire:model="email" :label="__('rbac::rbac.ui.user_email')" icon="envelope" :required="true" />
            <x-ui.input name="date" type="date" wire:model="date" :label="__('rbac::rbac.ui.preview_date')" :required="true" />
            <div class="flex items-end"><x-ui.button type="submit" icon="eye">{{ __('rbac::rbac.ui.preview_button') }}<span wire:loading wire:target="preview" class="sr-only">{{ __('common.ui.loading') }}</span></x-ui.button></div>
        </form>
    </x-ui.card>

    @if ($result)
        <div class="mt-4 space-y-4">
            <x-ui.card :title="$result['user']['name']">
                <p class="text-sm text-muted">{{ __('rbac::rbac.ui.preview_as_of', ['date' => \App\Support\Locale\DateText::date($result['date'])]) }}
                    @if ($result['mfa_required']) · {{ __('rbac::rbac.ui.mfa_required') }} @endif</p>
            </x-ui.card>

            @forelse ($result['assignments'] as $assignment)
                <x-ui.card :title="$assignment['role_name'].' · v'.$assignment['version']">
                    <p class="mb-2 text-sm text-muted">{{ __('rbac::rbac.ui.scope') }}: {{ implode(', ', $assignment['scopes']) }} · {{ $assignment['from'] }} – {{ $assignment['to'] ?? '∞' }}</p>
                    <ul class="flex flex-wrap gap-1.5">
                        @foreach ($assignment['permissions'] as $permission)
                            <li class="rounded-pill bg-light px-2.5 py-1 text-xs font-semibold text-royal">{{ $permission['key'] }}@if ($permission['critical']) <span class="sr-only">{{ __('rbac::rbac.ui.critical') }}</span> ⚠@endif</li>
                        @endforeach
                    </ul>
                    @if ($assignment['fields'])
                        <p class="mt-3 text-sm"><span class="font-semibold">{{ __('rbac::rbac.ui.fields') }}:</span>
                            @foreach ($assignment['fields'] as $field => $level) {{ $field }} ({{ __('rbac::rbac.ui.field_'.$level) }})@if (! $loop->last), @endif @endforeach</p>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state variant="no-data" :title="__('rbac::rbac.ui.no_assignments')" :description="__('rbac::rbac.ui.no_assignments_body')" icon="shield-exclamation" /></x-ui.card>
            @endforelse

            @if ($result['pending'])
                <x-ui.card :title="__('rbac::rbac.ui.pending_grants')">
                    <ul class="text-sm">@foreach ($result['pending'] as $p)<li>{{ $p['role_name'] }} ({{ $p['from'] }})</li>@endforeach</ul>
                </x-ui.card>
            @endif

            <x-ui.card :title="__('rbac::rbac.ui.simulate')">
                <form wire:submit="simulate" class="grid gap-4 md:grid-cols-4" novalidate>
                    <label class="block text-sm font-medium md:col-span-2">{{ __('rbac::rbac.ui.permission') }}
                        <select wire:model="permission" class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white px-3 text-base shadow-soft sm:text-sm">
                            <option value="">—</option>
                            @foreach ($permissions as $key)<option value="{{ $key }}">{{ $key }}</option>@endforeach
                        </select>
                    </label>
                    <x-ui.input name="site" wire:model="site" :label="__('rbac::rbac.ui.attr_site')" />
                    <x-ui.input name="project" wire:model="project" :label="__('rbac::rbac.ui.attr_project')" />
                    <x-ui.input name="owner" wire:model="owner" :label="__('rbac::rbac.ui.attr_owner')" />
                    <div class="flex items-end"><x-ui.button type="submit" variant="secondary" icon="beaker">{{ __('rbac::rbac.ui.simulate') }}</x-ui.button></div>
                </form>
                @if ($answer)
                    <x-ui.alert class="mt-4" :variant="$answer['allowed'] ? 'success' : 'error'">
                        {{ $answer['allowed'] ? __('rbac::rbac.ui.allowed') : __('rbac::rbac.ui.denied') }}
                        @unless ($answer['allowed']) — {{ __('rbac::rbac.denial.'.$answer['reason']) }} @endunless
                    </x-ui.alert>
                @endif
            </x-ui.card>
        </div>
    @endif
</div>
