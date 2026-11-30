@php
    use App\Modules\Config\ParameterFormatter as F;
    use App\Support\Scope\Access;
    $openTone = ['draft' => 'new', 'validated' => 'pending'];
@endphp
<x-layouts.management :title="__('cfg::cfg.ui.title')" :description="__('cfg::cfg.ui.description')" :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('cfg::cfg.ui.title')]]">
    <x-nav.settings />
    @include('cfg::partials.feedback')

    <form method="GET" action="{{ route('cfg.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('common.ui.search_placeholder')" /></div>
        <div class="w-44">
            <x-ui.select name="group" :label="__('cfg::cfg.ui.group')" :placeholder="__('common.ui.all')">
                @foreach ($groups as $g)<option value="{{ $g }}" @selected($group === $g)>{{ __('cfg::cfg.groups.'.$g) }}</option>@endforeach
            </x-ui.select>
        </div>
        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
            <input type="checkbox" name="provisional" value="1" @checked($provisional) class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
            {{ __('cfg::cfg.ui.only_provisional') }}
        </label>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($search !== '' || $group !== '' || $provisional)<x-ui.button :href="route('cfg.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
        @access('CFG.configure')
            <x-ui.button :href="route('cfg.import')" variant="secondary" icon="arrow-up-tray" class="ml-auto">{{ __('cfg::cfg.ui.import') }}</x-ui.button>
        @endaccess
    </form>

    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('cfg::cfg.ui.results', ['count' => $items->count()]) }}</p>

    <div class="space-y-3">
        @forelse ($items as $i)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold break-words">{{ $i['label'] }}</h2>
                            @if ($i['critical'])<x-ui.status-chip status="pending" :label="__('cfg::cfg.ui.critical')" />@endif
                            @if ($i['provisional'])<x-ui.status-chip status="new" :label="__('cfg::cfg.ui.provisional', ['dec' => $i['dec']])" />@endif
                            @if ($i['open'])<x-ui.status-chip :status="$openTone[$i['open']]" :label="__('cfg::cfg.state.'.$i['open'])" />@endif
                            @if ($i['scheduled'])<x-ui.status-chip status="approved" :label="__('cfg::cfg.state.scheduled')" />@endif
                        </div>
                        <p class="mt-0.5"><code class="text-xs text-muted">{{ $i['key'] }}</code></p>
                        <p class="mt-1">{{ __('cfg::cfg.ui.current_value') }}: <strong class="tabular-nums break-words">{{ F::display($i, $i['current']) }}</strong>
                            <span class="text-muted">· {{ $i['source'] ? __('cfg::cfg.ui.version_n', ['n' => $i['source']]) : __('cfg::cfg.ui.default_value') }}</span></p>
                    </div>
                    <x-ui.button :href="route('cfg.show', $i['key'])" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('cfg::cfg.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="cog-6-tooth" :title="__('common.ui.empty_no_results_title')" :description="__('common.ui.empty_no_results_body')" /></x-ui.card>
        @endforelse
    </div>
</x-layouts.management>
