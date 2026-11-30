@php use App\Support\Concurrency\RecordVersion; use Illuminate\Support\Str; $flags = ['uses_balance', 'requires_attachment', 'is_paid']; @endphp
<x-layouts.management :title="__('lev::lev.ui.types')" :description="__('lev::lev.ui.types_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.types')]]">
    <x-nav.time /><x-nav.leave />
    @include('lev::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($types as $t)
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $t->name }}</h2><code class="text-xs">{{ $t->code }}</code>@include('lev::status', ['status' => $t->status])</div>
                    <p class="mt-1 flex flex-wrap gap-2 text-sm text-muted">@foreach ($flags as $f)<span>{{ __('lev::lev.flag.'.$f) }}: {{ __($t->{$f} ? 'lev::lev.ui.yes' : 'lev::lev.ui.no') }}</span>@endforeach</p>
                    @if ($canUpdate && $t->status === 'active')
                        <details class="mt-2">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('lev::lev.ui.edit') }}</summary>
                            <form method="POST" action="{{ route('lev.types.update', $t) }}" class="mt-2 grid gap-3 sm:grid-cols-2">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($t) }}">
                                <x-ui.input name="name" id="name-{{ $t->id }}" :label="__('lev::lev.ui.name')" :value="$t->name" :required="true" />
                                @foreach ($flags as $f)<x-ui.select :name="$f" id="{{ $f }}-{{ $t->id }}" :label="__('lev::lev.flag.'.$f)"><option value="1" @selected($t->{$f})>{{ __('lev::lev.ui.yes') }}</option><option value="0" @selected(! $t->{$f})>{{ __('lev::lev.ui.no') }}</option></x-ui.select>@endforeach
                                <div><x-ui.button type="submit" size="sm" icon="check">{{ __('lev::lev.ui.save') }}</x-ui.button></div>
                            </form>
                        </details>
                        <x-ui.modal-confirm id="type-off-{{ $t->id }}" class="mt-2" :name="$t->code.' · '.$t->name" :title="__('lev::lev.ui.deactivate_title')" :impact="__('lev::lev.ui.deactivate_impact')" :confirm-label="__('lev::lev.ui.deactivate')"
                            :action="route('lev.types.deactivate', $t)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="no-symbol">{{ __('lev::lev.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="sun" :title="__('lev::lev.ui.types_empty_title')" :description="__('lev::lev.ui.types_empty_body')" /></x-ui.card>
            @endforelse
        </div>
        @if ($canCreate)
            <x-ui.card :title="__('lev::lev.ui.add_type')" class="xl:self-start">
                <form method="POST" action="{{ route('lev.types.store') }}" class="space-y-3">@csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="code" :label="__('lev::lev.ui.code')" :value="old('code')" :required="true" :hint="__('lev::lev.ui.code_hint')" />
                    <x-ui.input name="name" :label="__('lev::lev.ui.name')" :value="old('name')" :required="true" />
                    @foreach ($flags as $f)<x-ui.select :name="$f" :label="__('lev::lev.flag.'.$f)" :required="true" :placeholder="__('common.ui.choose')"><option value="1" @selected(old($f) === '1')>{{ __('lev::lev.ui.yes') }}</option><option value="0" @selected(old($f) === '0')>{{ __('lev::lev.ui.no') }}</option></x-ui.select>@endforeach
                    <x-ui.button type="submit" icon="plus">{{ __('lev::lev.ui.save') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
