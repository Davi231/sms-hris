@php
    use App\Support\Concurrency\RecordVersion;
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
    $codes = fn ($p) => $p->days->map(fn ($d) => $d->template?->code ?? 'OFF')->implode(', ');
@endphp
<x-layouts.management :title="__('shf::shf.ui.patterns')" :description="__('shf::shf.ui.patterns_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.patterns')]]">
    <x-nav.time />
    @include('shf::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-2">
        <div class="space-y-3">
            <h2 class="font-display text-lg font-bold">{{ __('shf::shf.ui.rotation') }}</h2>
            @forelse ($patterns as $p)
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-2"><h3 class="font-semibold break-words">{{ $p->name }}</h3><code class="text-xs">{{ $p->code }}</code>@include('shf::state', ['state' => $p->status])</div>
                    <p class="mt-1 text-sm text-muted">{{ $p->site?->name ?? __('shf::shf.ui.all_sites') }} · {{ __('shf::shf.ui.cycle', ['count' => $p->days->count()]) }}</p>
                    <p class="mt-1 text-sm break-words">{{ $codes($p) }}</p>
                    @if ($editable[$p->id] && $p->status === 'active')
                        <details class="mt-2">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('shf::shf.ui.edit') }}</summary>
                            <form method="POST" action="{{ route('shf.patterns.update', $p) }}" class="mt-2 space-y-3">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($p, $p->days()->get()) }}">
                                <x-ui.input name="name" id="pname-{{ $p->id }}" :label="__('shf::shf.ui.name')" :value="$p->name" :required="true" />
                                <x-ui.input name="days" id="pdays-{{ $p->id }}" :label="__('shf::shf.ui.pattern_days')" :value="$codes($p)" :required="true" :hint="__('shf::shf.ui.pattern_days_hint')" />
                                <x-ui.button type="submit" size="sm" icon="check">{{ __('shf::shf.ui.save') }}</x-ui.button>
                            </form>
                        </details>
                        <x-ui.modal-confirm id="pattern-off-{{ $p->id }}" class="mt-2" :name="$p->code.' · '.$p->name" :title="__('shf::shf.ui.deactivate_title')" :impact="__('shf::shf.ui.deactivate_pattern_impact')" :confirm-label="__('shf::shf.ui.deactivate')"
                            :action="route('shf.patterns.deactivate', $p)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="no-symbol">{{ __('shf::shf.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="arrow-path" :title="__('shf::shf.ui.patterns_empty_title')" :description="__('shf::shf.ui.patterns_empty_body')" /></x-ui.card>
            @endforelse
            @if ($canConfigure)
                <x-ui.card :title="__('shf::shf.ui.add_pattern')">
                    <form method="POST" action="{{ route('shf.patterns.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" id="new-pattern-code" :label="__('shf::shf.ui.code')" :value="old('code')" :required="true" :hint="__('shf::shf.ui.code_hint')" />
                        <x-ui.input name="name" id="new-pattern-name" :label="__('shf::shf.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.select name="site_id" id="new-pattern-site" :label="__('shf::shf.ui.site')" :required="! $companyWide" :placeholder="$companyWide ? __('shf::shf.ui.all_sites') : __('common.ui.choose')">
                            @foreach ($sites as $id => $name)<option value="{{ $id }}" @selected((int) old('site_id') === (int) $id)>{{ $name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="days" id="new-pattern-days" :label="__('shf::shf.ui.pattern_days')" :value="old('days')" :required="true" :hint="__('shf::shf.ui.pattern_days_hint')" />
                        <x-ui.button type="submit" icon="plus">{{ __('shf::shf.ui.save') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>
        <div class="space-y-3">
            <h2 class="font-display text-lg font-bold">{{ __('shf::shf.ui.exceptions') }}</h2>
            @forelse ($exceptions as $x)
                <x-ui.card>
                    <p class="text-sm"><span class="font-semibold break-words">{{ $x->name }}</span> · <span class="tabular-nums">{{ DateText::date($x->date) }}</span> · <span class="text-muted">{{ $x->site?->name ?? __('shf::shf.ui.all_sites') }}</span></p>
                    @if ($editableExceptions[$x->id])
                        <details>
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('shf::shf.ui.edit') }}</summary>
                            <form method="POST" action="{{ route('shf.exceptions.update', $x) }}" class="mt-2 space-y-3">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($x) }}">
                                <x-ui.input name="date" id="xdate-{{ $x->id }}" type="date" :label="__('shf::shf.ui.date')" :value="$x->date->toDateString()" :required="true" />
                                <x-ui.input name="name" id="xname-{{ $x->id }}" :label="__('shf::shf.ui.name')" :value="$x->name" :required="true" />
                                <x-ui.button type="submit" size="sm" icon="check">{{ __('shf::shf.ui.save') }}</x-ui.button>
                            </form>
                        </details>
                        <x-ui.modal-confirm id="exception-off-{{ $x->id }}" :name="$x->name.' · '.DateText::date($x->date)" :title="__('shf::shf.ui.deactivate_title')" :impact="__('shf::shf.ui.deactivate_exception_impact')" :confirm-label="__('shf::shf.ui.deactivate')"
                            :action="route('shf.exceptions.deactivate', $x)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="no-symbol">{{ __('shf::shf.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="calendar" :title="__('shf::shf.ui.exceptions_empty_title')" :description="__('shf::shf.ui.exceptions_empty_body')" /></x-ui.card>
            @endforelse
            @if ($canConfigure)
                <x-ui.card :title="__('shf::shf.ui.add_exception')">
                    <form method="POST" action="{{ route('shf.exceptions.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="date" id="new-exception-date" type="date" :label="__('shf::shf.ui.date')" :value="old('date')" :required="true" />
                        <x-ui.input name="name" id="new-exception-name" :label="__('shf::shf.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.select name="site_id" id="new-exception-site" :label="__('shf::shf.ui.site')" :required="! $companyWide" :placeholder="$companyWide ? __('shf::shf.ui.all_sites') : __('common.ui.choose')">
                            @foreach ($sites as $id => $name)<option value="{{ $id }}" @selected((int) old('site_id') === (int) $id)>{{ $name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.button type="submit" icon="plus">{{ __('shf::shf.ui.save') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
