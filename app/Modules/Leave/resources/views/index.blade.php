@php use App\Modules\Leave\Models\LeaveRequest; use App\Support\Locale\DateText; $filtered = $status !== '' || $type > 0 || $search !== ''; @endphp
<x-layouts.management :title="__('lev::lev.ui.title')" :description="__('lev::lev.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.title')]]">
    <x-nav.time /><x-nav.leave />
    @include('lev::partials_feedback')
    <form method="GET" action="{{ route('lev.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('lev::lev.ui.search_placeholder')" /></div>
        <div class="w-48"><x-ui.select name="type" :label="__('lev::lev.ui.type')" :placeholder="__('common.ui.all')">@foreach ($types as $id => $name)<option value="{{ $id }}" @selected($type === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
        <div class="w-52"><x-ui.select name="status" :label="__('lev::lev.ui.status')" :placeholder="__('common.ui.all')">@foreach (LeaveRequest::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('lev::lev.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('lev.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ __('lev::lev.ui.results', ['count' => $rows->total()]) }}</p>
        @if ($canCreate)<x-ui.button :href="route('lev.create')" icon="plus">{{ __('lev::lev.ui.record') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $r)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $r->employee->full_name }}</h2>@include('lev::status', ['status' => $r->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $r->number() }} · {{ $r->type->name }} · {{ $r->site?->name ?? __('lev::lev.ui.no_site') }}</p>
                        <p class="mt-0.5 tabular-nums">{{ DateText::date($r->start_date) }} – {{ DateText::date($r->end_date) }} · {{ __('lev::lev.ui.day_count', ['count' => $r->days]) }}</p></div>
                    <x-ui.button :href="route('lev.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('lev::lev.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="sun" :title="$filtered ? __('common.ui.empty_no_results_title') : __('lev::lev.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('lev::lev.ui.empty_body')" /></x-ui.card>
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
