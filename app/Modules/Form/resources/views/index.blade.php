@php use App\Modules\Form\Models\FormTemplate; $filtered = $status !== '' || $search !== ''; @endphp
<x-layouts.management :title="__('frm::frm.ui.title')" :description="__('frm::frm.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title')]]">
    <x-nav.work />
    @include('frm::partials_feedback')
    <form method="GET" action="{{ route('frm.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('frm::frm.ui.search_placeholder')" /></div>
        <div class="w-48"><x-ui.select name="status" :label="__('frm::frm.ui.status')" :placeholder="__('common.ui.all')">@foreach (FormTemplate::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('frm::frm.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('frm.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ __('frm::frm.ui.results', ['count' => $rows->total()]) }}</p>
        @if ($canCreate)<x-ui.button :href="route('frm.create')" icon="plus">{{ __('frm::frm.ui.new_template') }}</x-ui.button>@endif
    </div>
    <div class="space-y-3">
        @forelse ($rows as $template)
            @php
                $draft = $template->versions->firstWhere('status', 'draft');
                $live = $template->versions->where('status', 'published')->filter(fn ($v) => $v->effective_from->toDateString() <= $today)->sortBy([['effective_from', 'desc'], ['version', 'desc']])->first();
                $shown = $live ?? $draft ?? $template->versions->last();
            @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $shown->name }}</h2>@include('frm::status', ['status' => $template->status])</div>
                        <p class="mt-0.5 text-muted break-words">{{ $template->code }} · {{ __('frm::frm.ui.field_count', ['count' => $shown->fields->count()]) }}
                            @if ($live) · {{ __('frm::frm.ui.live_version', ['version' => $live->version]) }}@endif @if ($draft) · {{ __('frm::frm.ui.has_draft', ['version' => $draft->version]) }}@endif</p>
                    </div>
                    <x-ui.button :href="route('frm.show', $template)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('frm::frm.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="document-text" :title="$filtered ? __('common.ui.empty_no_results_title') : __('frm::frm.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('frm::frm.ui.empty_body')" /></x-ui.card>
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
