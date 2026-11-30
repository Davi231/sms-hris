@php use App\Modules\Contract\Models\Contract; use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('ctr::ctr.ui.title')" :description="__('ctr::ctr.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('ctr::ctr.ui.title'), 'href' => route('ctr.index')]]">
    <x-nav.administration />
    @include('ctr::feedback')
    <form method="GET" action="{{ route('ctr.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('ctr::ctr.ui.status')" :placeholder="__('common.ui.all')">@foreach (Contract::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('ctr::ctr.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
    </form>
    <div class="mb-3 flex flex-wrap justify-end gap-2"><x-ui.button :href="route('ctr.templates')" variant="secondary" icon="document-text">{{ __('ctr::ctr.ui.templates') }}</x-ui.button>
        @if ($canCreate)<x-ui.button :href="route('ctr.generate')" icon="plus">{{ __('ctr::ctr.ui.generate') }}</x-ui.button>@endif</div>
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $c->employee->full_name }}</h2>@include('ctr::status', ['status' => $c->displayStatus()])</div>
                    <p class="text-muted break-words">{{ $c->label() }} · {{ $c->template->name }}</p><p class="tabular-nums">{{ DateText::date($c->start_date) }} – {{ DateText::date($c->end_date) ?? __('ctr::ctr.ui.open_ended') }}</p></div>
                <x-ui.button :href="route('ctr.show', $c)" variant="secondary" size="sm" icon="arrow-right">{{ __('ctr::ctr.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="document-check" :title="$search !== '' || $status !== '' ? __('common.ui.empty_no_results_title') : __('ctr::ctr.ui.empty_title')" :description="__('ctr::ctr.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
    </div>
</x-layouts.management>
