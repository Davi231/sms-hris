@php use App\Modules\Overtime\Models\OvertimeRequest; $filtered = $status !== '' || $search !== '' || $from !== null || $to !== null; @endphp
<x-layouts.management :title="__('ovt::ovt.ui.title')" :description="__('ovt::ovt.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('ovt::ovt.ui.title')]]">
    <x-nav.time /><x-nav.overtime />
    @include('ovt::partials_feedback')
    <form method="GET" action="{{ route('ovt.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('ovt::ovt.ui.search_placeholder')" /></div>
        <div class="w-52"><x-ui.select name="status" :label="__('ovt::ovt.ui.status')" :placeholder="__('common.ui.all')">@foreach (OvertimeRequest::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('ovt::ovt.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="w-44"><x-ui.input name="from" type="date" :label="__('ovt::ovt.ui.from')" :value="$from" /></div>
        <div class="w-44"><x-ui.input name="to" type="date" :label="__('ovt::ovt.ui.to')" :value="$to" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('ovt.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('ovt::ovt.ui.results', ['count' => $rows->total()]) }}</p>
    <div class="space-y-3">
        @forelse ($rows as $r)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $r->employee->full_name }}</h2>@include('ovt::status', ['status' => $r->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $r->number() }} · {{ $r->site?->name ?? __('ovt::ovt.ui.no_site') }}</p>
                        <p class="mt-0.5">@include('ovt::plan', ['overtime' => $r])</p>
                        @if ($r->verified_at)<p class="mt-0.5 font-semibold">{{ __('ovt::ovt.ui.verified_line', ['count' => $r->verified_minutes]) }}</p>
                        @elseif ($r->counted_minutes !== null)<p class="mt-0.5">{{ __('ovt::ovt.ui.counted_line', ['counted' => $r->counted_minutes, 'excess' => $r->excess_minutes]) }}</p>@endif
                        @include('ovt::flags', ['overtime' => $r])</div>
                    <x-ui.button :href="route('ovt.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('ovt::ovt.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="clock" :title="$filtered ? __('common.ui.empty_no_results_title') : __('ovt::ovt.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('ovt::ovt.ui.empty_body')" /></x-ui.card>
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
