@php use App\Modules\Kpi\Models\KpiTemplate; $filtered = $status !== '' || $search !== ''; @endphp
<x-layouts.management :title="__('kpi::kpi.ui.templates')" :description="__('kpi::kpi.ui.templates_description')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.templates')]]">
    <x-nav.work />
    @include('kpi::feedback')
    <form method="GET" action="{{ route('kpi.templates') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('kpi::kpi.ui.status')" :placeholder="__('common.ui.all')">@foreach (KpiTemplate::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('kpi::kpi.template_status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('kpi.templates')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    @if ($canCreate)<div class="mb-3 flex justify-end"><x-ui.button :href="route('kpi.templates.create')" icon="plus">{{ __('kpi::kpi.ui.new_template') }}</x-ui.button></div>@endif
    <div class="space-y-3">
        @forelse ($rows as $template)
            @php $shown = $template->versions->where('status', 'active')->last() ?? $template->versions->last(); @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $shown->name }}</h2>@include('kpi::status', ['status' => $template->status, 'set' => 'template_status'])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $template->code }} · {{ __('kpi::kpi.ui.version', ['number' => $shown->version]) }} · {{ trans_choice('kpi::kpi.ui.indicator_count', $shown->indicators->count(), ['count' => $shown->indicators->count()]) }}</p></div>
                    <x-ui.button :href="route('kpi.templates.show', $template)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('kpi::kpi.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="document-text" :title="$filtered ? __('common.ui.empty_no_results_title') : __('kpi::kpi.ui.templates_empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('kpi::kpi.ui.templates_empty_body')" /></x-ui.card>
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
