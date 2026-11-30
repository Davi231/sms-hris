@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('apr::apr.ui.delegations')" :breadcrumbs="[['label' => __('apr::apr.ui.title'), 'href' => route('approvals.index')], ['label' => __('apr::apr.ui.delegations')]]">
    @include('apr::partials.feedback')

    <div class="grid gap-4 xl:grid-cols-3">
        <x-ui.card :title="__('apr::apr.ui.delegation_new')" class="xl:order-2">
            <form method="POST" action="{{ route('approvals.delegations.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                <p class="text-sm text-muted">{{ __('apr::apr.ui.delegation_note') }}</p>
                <x-ui.input name="delegate_email" type="email" :label="__('apr::apr.ui.delegate_email')" :value="old('delegate_email')" :required="true" />
                <fieldset>
                    <legend class="mb-1 text-sm font-medium">{{ __('apr::apr.ui.types') }}</legend>
                    @forelse ($types as $key => $label)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                            <input type="checkbox" name="transaction_types[]" value="{{ $key }}" @checked(in_array($key, (array) old('transaction_types', [])))
                                   class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">{{ $label }}
                        </label>
                    @empty
                        <p class="text-sm text-muted">{{ __('apr::apr.ui.no_types') }}</p>
                    @endforelse
                    @error('transaction_types')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </fieldset>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input name="effective_from" type="date" :label="__('apr::apr.ui.from')" :value="old('effective_from', \App\Support\Time\BusinessDate::today())" :required="true" />
                    <x-ui.input name="effective_to" type="date" :label="__('apr::apr.ui.to')" :value="old('effective_to')" :required="true" />
                </div>
                <x-ui.input name="reason" :label="__('apr::apr.ui.reason')" :value="old('reason')" />
                <x-ui.button type="submit" icon="plus">{{ __('apr::apr.ui.delegation_new') }}</x-ui.button>
            </form>
        </x-ui.card>

        <div class="space-y-4 xl:order-1 xl:col-span-2">
            <x-ui.card :title="__('apr::apr.ui.my_delegations')">
                @forelse ($mine as $d)
                    <div class="flex flex-col gap-2 border-b border-line py-3 first:pt-0 last:border-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold break-words">{{ $d->delegate?->name }}</p>
                            <p class="text-muted">{{ collect($d->transaction_types)->map(fn ($t) => app(\App\Modules\Approval\ApprovalTypes::class)->label($t))->implode(', ') }}</p>
                            <p class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::date($d->effective_from) }} – {{ \App\Support\Locale\DateText::date($d->effective_to) }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-ui.status-chip :status="$d->status === 'active' ? 'approved' : 'rejected'" :label="$d->status === 'active' ? __('apr::apr.ui.state.active') : __('apr::apr.ui.state.revoked')" />
                            @if ($d->status === 'active')
                                <x-ui.modal-confirm :id="'apr-revoke-'.$d->id" :name="$d->delegate?->name ?? ''" :title="__('apr::apr.ui.revoke')" :impact="__('apr::apr.ui.revoke_impact')" :confirm-label="__('apr::apr.ui.revoke')"
                                                    :action="route('approvals.delegations.revoke', $d)" :reason="false" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-mark">{{ __('apr::apr.ui.revoke') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @endif
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state icon="users" :title="__('apr::apr.ui.no_delegations')" :description="__('apr::apr.ui.delegation_note')" />
                @endforelse
            </x-ui.card>

            @if ($received->isNotEmpty())
                <x-ui.card :title="__('apr::apr.ui.received_delegations')">
                    @foreach ($received as $d)
                        <p class="border-b border-line py-2 text-sm last:border-0"><strong>{{ $d->delegator?->name }}</strong> · {{ collect($d->transaction_types)->map(fn ($t) => app(\App\Modules\Approval\ApprovalTypes::class)->label($t))->implode(', ') }}
                            · <span class="tabular-nums text-muted">{{ \App\Support\Locale\DateText::date($d->effective_from) }} – {{ \App\Support\Locale\DateText::date($d->effective_to) }}</span></p>
                    @endforeach
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
