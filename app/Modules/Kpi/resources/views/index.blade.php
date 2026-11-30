@php use App\Modules\Kpi\KpiText; use App\Modules\Kpi\Models\KpiAssessment;
    $filtered = $filters['period'] !== '' || $filters['status'] !== '' || $filters['site'] || $filters['search'] !== ''; @endphp
<x-layouts.management :title="__('kpi::kpi.ui.title')" :description="__('kpi::kpi.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.title')]]">
    <x-nav.work />
    @include('kpi::feedback')
    <form method="GET" action="{{ route('kpi.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$filters['search']" icon="magnifying-glass" type="search" :placeholder="__('kpi::kpi.ui.search_placeholder')" /></div>
        <div class="w-44"><x-ui.input name="period" type="month" :label="__('kpi::kpi.ui.period')" :value="$filters['period']" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('kpi::kpi.ui.status')" :placeholder="__('common.ui.all')">@foreach (KpiAssessment::STATUSES as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('kpi::kpi.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="w-48"><x-ui.select name="site" :label="__('kpi::kpi.ui.site')" :placeholder="__('common.ui.all')">@foreach ($sites as $id => $name)<option value="{{ $id }}" @selected($filters['site'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('kpi.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <ul class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('kpi::kpi.ui.recap') }}">
        @foreach (KpiAssessment::STATUSES as $s)<li class="rounded-pill bg-white px-3 py-1 shadow-soft tabular-nums" data-recap="{{ $s }}">{{ __('kpi::kpi.status.'.$s) }}: <strong>{{ $counts->get($s, 0) }}</strong></li>@endforeach
    </ul>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ trans_choice('kpi::kpi.ui.results', $rows->total(), ['count' => $rows->total()]) }}</p>
        @if ($canAssign)<x-ui.button :href="route('kpi.assign.form')" icon="plus">{{ __('kpi::kpi.ui.assign') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $r)
            @php
                $result = in_array($r->getAttribute('status'), ['calculated', 'in_review', 'returned', 'final'], true) ? $totals->get($r->id.':'.$r->revision) : null;
                $own = $r->employee->user_id === auth()->id();
            @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $r->employee->full_name }}</h2>@include('kpi::status', ['status' => $r->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $r->number() }} · {{ $r->employee->employee_number }} · {{ $r->templateVersion->name }}@if ($r->site) · {{ $r->site->name }}@endif</p>
                        <p class="mt-0.5 tabular-nums">{{ KpiText::period($r->period_start) }} · {{ __('kpi::kpi.ui.total') }}: <strong>{{ $result && ! $own ? KpiText::score($result->total) : __('kpi::kpi.ui.not_available') }}</strong></p></div>
                    <x-ui.button :href="route('kpi.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('kpi::kpi.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="chart-bar-square" :title="$filtered ? __('common.ui.empty_no_results_title') : __('kpi::kpi.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('kpi::kpi.ui.empty_body')" /></x-ui.card>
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
