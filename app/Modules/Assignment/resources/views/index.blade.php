@php
    use App\Modules\Assignment\Models\Assignment;
    $filtered = $search !== '' || $status !== '' || $client > 0 || $project > 0 || $site > 0 || $position > 0 || $on !== '' || $startFrom !== '' || $endTo !== '';
    $selects = ['client' => [$client, $clientFilter], 'project' => [$project, $projectFilter], 'site' => [$site, $siteFilter], 'position' => [$position, $positionFilter]];
@endphp
<x-layouts.management :title="__('asn::asn.ui.title')" :description="__('asn::asn.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('asn::asn.ui.title')]]">
    <x-nav.clients />
    @include('asn::partials_feedback')

    <form method="GET" action="{{ route('asn.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-56 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('asn::asn.ui.search_placeholder')" /></div>
        @foreach ($selects as $name => [$selected, $options])
            <div class="w-44">
                <x-ui.select :name="$name" :label="__('asn::asn.ui.'.$name)" :placeholder="__('common.ui.all')">
                    @foreach ($options as $id => $label)<option value="{{ $id }}" @selected($selected === (int) $id)>{{ $label }}</option>@endforeach
                </x-ui.select>
            </div>
        @endforeach
        <div class="w-40">
            <x-ui.select name="status" :label="__('asn::asn.ui.status')" :placeholder="__('common.ui.all')">
                @foreach (Assignment::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('asn::asn.status.'.$s) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-44"><x-ui.input name="on" type="date" :label="__('asn::asn.ui.on_date')" :value="$on" /></div>
        <div class="w-44"><x-ui.input name="start_from" type="date" :label="__('asn::asn.ui.start_from')" :value="$startFrom" /></div>
        <div class="w-44"><x-ui.input name="end_to" type="date" :label="__('asn::asn.ui.end_to')" :value="$endTo" /></div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('asn.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ __('asn::asn.ui.results', ['count' => $rows->total()]) }}</p>
        @if ($canCreate)<x-ui.button :href="route('asn.create')" icon="plus">{{ __('asn::asn.ui.add') }}</x-ui.button>@endif
    </div>

    <div class="space-y-3">
        @forelse ($rows as $a)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold break-words">{{ $a->employee->full_name }}</h2>
                            @include('asn::status', ['status' => $a->statusOn()])
                        </div>
                        <p class="mt-0.5 text-muted break-words"><code class="text-xs">{{ $a->employee->employee_number }}</code> · {{ $positionNames->get($a->position_id, '–') }}</p>
                        <p class="mt-0.5 break-words">{{ $a->project->name }} · {{ $a->site->name }} <span class="text-muted">({{ $a->project->client?->name }})</span></p>
                        <p class="mt-0.5 text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::date($a->start_date) }} – {{ \App\Support\Locale\DateText::date($a->end_date) }} {{ $a->site->timezoneLabel() }}</p>
                    </div>
                    <x-ui.button :href="route('asn.show', $a)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('asn::asn.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card>
                <x-ui.empty-state icon="user-group" :title="$filtered ? __('common.ui.empty_no_results_title') : __('asn::asn.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('asn::asn.ui.empty_body')" />
            </x-ui.card>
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
