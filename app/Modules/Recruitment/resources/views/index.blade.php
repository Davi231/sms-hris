@php use App\Modules\Recruitment\Models\Vacancy; use App\Support\Locale\DateText; $filtered = $status !== '' || $search !== ''; @endphp
<x-layouts.management :title="__('ats::ats.ui.title')" :description="__('ats::ats.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('ats::ats.ui.title')]]">
    <x-nav.recruitment />
    @include('ats::feedback')
    <form method="GET" action="{{ route('ats.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" :placeholder="__('ats::ats.ui.search_placeholder')" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('ats::ats.ui.status')" :placeholder="__('common.ui.all')">@foreach (Vacancy::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('ats::ats.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('ats.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ trans_choice('ats::ats.ui.results', $rows->total(), ['count' => $rows->total()]) }}</p>
        @can('ASM.view')<x-ui.button :href="route('asm.index')" variant="secondary" icon="clipboard-document-check">{{ __('asm::asm.ui.title') }}</x-ui.button>@endcan
        @can('ATS.update')<x-ui.button :href="route('ats.stages')" variant="secondary" icon="adjustments-horizontal">{{ __('ats::ats.ui.stages') }}</x-ui.button>@endcan
        @if ($canCreate)<x-ui.button :href="route('ats.create')" icon="plus">{{ __('ats::ats.ui.create') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $v)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $v->title }}</h2>@include('ats::status', ['status' => $v->expired() ? 'expired' : $v->getAttribute('status')])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $v->number() }} · {{ $positions->get($v->position_id) }} · {{ $v->project->name }}@if ($v->site) · {{ $v->site->name }}@endif</p>
                        <p class="mt-0.5 tabular-nums">{{ __('ats::ats.ui.period', ['from' => DateText::date($v->opens_on), 'to' => DateText::date($v->closes_on)]) }} · {{ __('ats::ats.ui.openings', ['count' => $v->quantity]) }}</p></div>
                    <x-ui.button :href="route('ats.show', $v)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('ats::ats.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="briefcase" :title="$filtered ? __('common.ui.empty_no_results_title') : __('ats::ats.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('ats::ats.ui.empty_body')" /></x-ui.card>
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
