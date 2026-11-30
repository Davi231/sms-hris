@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('att::att.ui.corrections')" :description="__('att::att.ui.corrections_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.corrections')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('att.corrections') }}" class="flex flex-wrap items-end gap-3">
            <div class="w-52"><x-ui.select name="status" :label="__('att::att.ui.status')" :placeholder="__('common.ui.all')">@foreach (['in_review', 'approved', 'rejected', 'returned', 'cancelled'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('att::att.state.'.$s) }}</option>@endforeach</x-ui.select></div>
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        </form>
        @if ($canCreate)<x-ui.button :href="route('att.corrections.create')" icon="plus">{{ __('att::att.ui.new_correction') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold">{{ $c->number() }}</h2>@include('att::state', ['state' => $c->getAttribute('status')])</div>
                        <p class="mt-0.5 break-words">{{ $c->employee->full_name }} · {{ $c->site->name }} · <span class="tabular-nums">{{ DateText::date($c->work_date) }}</span></p></div>
                    <x-ui.button :href="route('att.corrections.show', $c)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('att::att.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="pencil-square" :title="$status !== '' ? __('common.ui.empty_no_results_title') : __('att::att.ui.corrections_empty')" :description="$status !== '' ? __('common.ui.empty_no_results_body') : __('att::att.ui.corrections_note')" /></x-ui.card>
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
