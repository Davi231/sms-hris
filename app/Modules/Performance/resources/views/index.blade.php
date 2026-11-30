@php use App\Modules\Kpi\KpiText; use App\Modules\Performance\Models\PerformanceReview;
    $filtered = $filters['period'] !== '' || $filters['status'] !== '' || $filters['site'] || $filters['search'] !== ''; @endphp
<x-layouts.management :title="__('per::per.ui.title')" :description="__('per::per.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('per::per.ui.title')]]">
    <x-nav.work />
    @include('per::feedback')
    <form method="GET" action="{{ route('per.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$filters['search']" icon="magnifying-glass" type="search" :placeholder="__('per::per.ui.search_placeholder')" /></div>
        <div class="w-44"><x-ui.input name="period" type="month" :label="__('per::per.ui.period')" :value="$filters['period']" /></div>
        <div class="w-56"><x-ui.select name="status" :label="__('per::per.ui.status')" :placeholder="__('common.ui.all')">@foreach (PerformanceReview::STATUSES as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('per::per.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="w-48"><x-ui.select name="site" :label="__('per::per.ui.site')" :placeholder="__('common.ui.all')">@foreach ($sites as $id => $name)<option value="{{ $id }}" @selected($filters['site'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('per.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <ul class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('per::per.ui.recap') }}">
        @foreach (PerformanceReview::STATUSES as $s)<li class="rounded-pill bg-white px-3 py-1 shadow-soft tabular-nums" data-recap="{{ $s }}">{{ __('per::per.status.'.$s) }}: <strong>{{ $counts->get($s, 0) }}</strong></li>@endforeach
    </ul>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ trans_choice('per::per.ui.results', $rows->total(), ['count' => $rows->total()]) }}</p>
        @if ($canCreate)<x-ui.button :href="route('per.create')" icon="plus">{{ __('per::per.ui.create') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $r)
            @php $v = $versions->get($r->id.':'.$r->revision); $own = $r->employee->user_id === auth()->id(); @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $r->employee->full_name }}</h2>@include('per::status', ['status' => $r->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $r->number() }} · {{ $r->employee->employee_number }}@if ($r->site) · {{ $r->site->name }}@endif</p>
                        <p class="mt-0.5 tabular-nums">{{ KpiText::period($r->period_start) }} · {{ __('per::per.ui.kpi_total') }}: <strong>{{ $own ? __('per::per.ui.hidden') : KpiText::score($v->kpi_total) }}</strong>
                            · {{ __('per::per.ui.manual_score') }}: <strong>{{ $own ? __('per::per.ui.hidden') : ($v->manual_score === null ? __('per::per.ui.not_available') : KpiText::value($v->manual_score)) }}</strong></p></div>
                    <x-ui.button :href="route('per.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('per::per.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="chart-bar-square" :title="$filtered ? __('common.ui.empty_no_results_title') : __('per::per.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('per::per.ui.empty_body')" /></x-ui.card>
        @endforelse
        @if ($rows->hasPages())
            <div class="flex items-center justify-between text-sm">
                <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
            </div>
        @endif
    </div>
</x-layouts.management>
