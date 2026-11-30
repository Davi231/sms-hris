@php use App\Modules\Work\Models\WorkReport; use App\Support\Locale\DateText;
    $filtered = $filters['site'] || $filters['template'] || $filters['status'] !== '' || $filters['search'] !== '' || $filters['from'] || $filters['to']; @endphp
<x-layouts.management :title="__('wrk::wrk.ui.title')" :description="__('wrk::wrk.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('wrk::wrk.ui.title')]]">
    <x-nav.work />
    @include('wrk::partials_feedback')
    <form method="GET" action="{{ route('wrk.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$filters['search']" icon="magnifying-glass" type="search" :placeholder="__('wrk::wrk.ui.search_placeholder')" /></div>
        <div class="w-48"><x-ui.select name="site" :label="__('wrk::wrk.ui.site')" :placeholder="__('common.ui.all')">@foreach ($sites as $id => $name)<option value="{{ $id }}" @selected($filters['site'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
        <div class="w-44"><x-ui.select name="template" :label="__('wrk::wrk.ui.template')" :placeholder="__('common.ui.all')">@foreach ($templates as $id => $code)<option value="{{ $id }}" @selected($filters['template'] === (int) $id)>{{ $code }}</option>@endforeach</x-ui.select></div>
        <div class="w-44"><x-ui.select name="status" :label="__('wrk::wrk.ui.status')" :placeholder="__('common.ui.all')">@foreach (WorkReport::STATUSES as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('wrk::wrk.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="w-40"><x-ui.input name="from" type="date" :label="__('wrk::wrk.ui.from')" :value="$filters['from']" /></div>
        <div class="w-40"><x-ui.input name="to" type="date" :label="__('wrk::wrk.ui.to')" :value="$filters['to']" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('wrk.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <ul class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('wrk::wrk.ui.recap') }}">
        @foreach (WorkReport::STATUSES as $s)<li class="rounded-pill bg-white px-3 py-1 shadow-soft tabular-nums" data-recap="{{ $s }}">{{ __('wrk::wrk.status.'.$s) }}: <strong>{{ $counts->get($s, 0) }}</strong></li>@endforeach
    </ul>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ __('wrk::wrk.ui.results', ['count' => $rows->total()]) }}</p>
        @if ($canExport)<x-ui.button :href="route('wrk.export', array_filter($filters))" variant="secondary" icon="arrow-down-tray" data-no-busy>{{ __('wrk::wrk.ui.export') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $r)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $r->employee->full_name }}</h2>@include('wrk::status', ['status' => $r->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $r->number() }} · {{ $r->templateVersion->name }} · {{ $r->site->name }}</p>
                        <p class="mt-0.5 tabular-nums">{{ DateText::date($r->work_date) }}</p></div>
                    <x-ui.button :href="route('wrk.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('wrk::wrk.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="clipboard-document-list" :title="$filtered ? __('common.ui.empty_no_results_title') : __('wrk::wrk.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('wrk::wrk.ui.empty_body')" /></x-ui.card>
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
