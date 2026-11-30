@php
    $query = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    $number = fn (int $n) => number_format($n, 0, ',', '.');
    $cards = [
        ['employees', 'users', $number($counts['employees'])],
        ['sites', 'map-pin', $number($counts['sites'])],
        ['projects', 'briefcase', $number($counts['projects'])],
        ['present', 'check-circle', $counts['scheduled'] === 0 ? null : $number($counts['present']).' / '.$number($counts['scheduled'])],
    ];
@endphp
<x-layouts.management :title="__('common.nav.management.dashboard')">
    <div class="on-dark relative mb-4 overflow-hidden rounded-card bg-hero p-6 text-white shadow-soft">
        <div class="pointer-events-none absolute -right-10 -top-16 size-56 rounded-full bg-white/10" aria-hidden="true"></div>
        <h2 class="font-display text-2xl font-extrabold break-words">{{ __('common.home.greeting', ['name' => $name]) }}</h2>
        <p class="mt-1 text-sm text-on-navy">{{ __('dash::dash.ui.welcome') }}</p>
    </div>
    <form method="GET" action="{{ route('management.home') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-44"><x-ui.input name="date" type="date" :label="__('dash::dash.ui.date')" :value="$filters['date']" /></div>
        <div class="w-44"><x-ui.select name="group" :label="__('dash::dash.ui.group')" :placeholder="__('common.ui.all')">@foreach ($options['groups'] as $g)<option value="{{ $g }}" @selected($filters['group'] === $g)>{{ __('pro::pro.groups.'.$g) }}</option>@endforeach</x-ui.select></div>
        @foreach (['region', 'project', 'site'] as $key)
            <div class="w-48"><x-ui.select :name="$key" :label="__('dash::dash.ui.'.$key)" :placeholder="__('common.ui.all')">@foreach ($options[$key] as $id => $label)<option value="{{ $id }}" @selected($filters[$key] === $id)>{{ $label }}</option>@endforeach</x-ui.select></div>
        @endforeach
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('management.home')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as [$metric, $icon, $value])
            @if ($canDrill && $value !== null)
                <a href="{{ route('dash.drill', ['metric' => $metric] + $query) }}" class="block rounded-card focus-visible:outline-2 focus-visible:outline-bright" data-card="{{ $metric }}"><x-ui.stat-card :label="__('dash::dash.metric.'.$metric)" :value="$value" :icon="$icon" /></a>
            @else
                <div data-card="{{ $metric }}"><x-ui.stat-card :label="__('dash::dash.metric.'.$metric)" :value="$value" :icon="$icon" /></div>
            @endif
        @endforeach
    </div>
    @if ($canDrill && $counts['scheduled'] > 0)
        <p class="mb-4 text-sm"><a href="{{ route('dash.drill', ['metric' => 'absent'] + $query) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('dash::dash.ui.absent_link', ['count' => $number($counts['scheduled'] - $counts['present'])]) }}</a></p>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card><h2 class="mb-3 font-display text-lg font-bold">{{ __('dash::dash.ui.distribution') }}</h2><x-ui.chart-donut :title="__('dash::dash.ui.distribution')" :segments="$distribution" :center-label="__('dash::dash.ui.employees')" /></x-ui.card>
        <x-ui.card><h2 class="mb-3 font-display text-lg font-bold">{{ __('dash::dash.ui.trend') }}</h2><x-ui.chart-line :title="__('dash::dash.ui.trend')" :labels="$trend['labels']" :values="$trend['values']" :min="0" :max="100" /></x-ui.card>
    </div>
    <x-ui.card class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm"><span class="font-display text-xl font-extrabold tabular-nums">{{ $number($pending) }}</span> {{ __('dash::dash.ui.pending') }}</p>
            <x-ui.button :href="route('approvals.index')" variant="secondary" icon="inbox">{{ __('dash::dash.ui.open_approvals') }}</x-ui.button>
        </div>
    </x-ui.card>
</x-layouts.management>
