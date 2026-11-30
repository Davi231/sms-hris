@php use App\Support\Locale\DateText; $filtered = $filters['q'] !== '' || $filters['position'] || $filters['location'] !== '' || $filters['service'] !== ''; @endphp
<x-layouts.career :title="__('car::car.ui.jobs_title')" :hero="true" :hero-title="__('car::car.ui.hero_title')" :hero-text="__('car::car.ui.hero_text')">
    <form method="GET" action="{{ route('career.public.jobs') }}" role="search" aria-label="{{ __('car::car.ui.filters') }}" class="mb-5 grid gap-3 rounded-card bg-white p-4 shadow-soft sm:grid-cols-2 lg:grid-cols-5">
        <input type="hidden" name="q" value="{{ $filters['q'] }}">{{-- kata kunci diketik di kotak cari pada hero --}}
        <div class="lg:col-span-2"><x-ui.select name="position" :label="__('car::car.ui.position')" :placeholder="__('common.ui.all')">@foreach ($positions as $id => $name)<option value="{{ $id }}" @selected($filters['position'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
        <x-ui.select name="location" :label="__('car::car.ui.location')" :placeholder="__('common.ui.all')">@foreach ($locations as $l)<option value="{{ $l }}" @selected($filters['location'] === $l)>{{ $l }}</option>@endforeach</x-ui.select>
        <x-ui.select name="service" :label="__('car::car.ui.service')" :placeholder="__('common.ui.all')">@foreach ($services as $s)<option value="{{ $s }}" @selected($filters['service'] === $s)>{{ __('pro::pro.groups.'.$s) }}</option>@endforeach</x-ui.select>
        <div class="flex items-end gap-2"><x-ui.button type="submit" variant="accent" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('career.public.jobs')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif</div>
    </form>
    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ trans_choice('car::car.ui.results', $jobs->count(), ['count' => $jobs->count()]) }}</p>
    <ul class="grid gap-3 md:grid-cols-2">
        @forelse ($jobs as $job)
            <li><a href="{{ route('career.public.show', $job['id']) }}" class="block h-full rounded-card bg-white p-4 shadow-soft transition hover:shadow-raised">
                <span class="block font-display text-lg font-bold break-words">{{ $job['title'] }}</span>
                <span class="mt-1 block text-sm text-muted break-words">{{ $job['position'] }} · {{ __('pro::pro.groups.'.$job['service']) }} · {{ $job['location'] }}</span>
                <span class="mt-2 block text-sm tabular-nums">{{ __('car::car.ui.closes', ['date' => DateText::date($job['closes_on'])]) }}</span></a></li>
        @empty
            <li class="md:col-span-2"><x-ui.card><x-ui.empty-state icon="briefcase" :title="$filtered ? __('common.ui.empty_no_results_title') : __('car::car.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('car::car.ui.empty_body')" /></x-ui.card></li>
        @endforelse
    </ul>
</x-layouts.career>
