@php
    use App\Modules\Site\Models\Site;
    use App\Support\Locale\DateText;
    $filtered = $search !== '' || $site > 0 || $project > 0 || $position > 0 || $unit > 0;
    $selects = ['site' => [$site, $siteFilter], 'project' => [$project, $projectFilter], 'position' => [$position, $positionFilter], 'unit' => [$unit, $unitFilter]];
    $shift = fn (int $days) => route('shf.index', array_merge(request()->query(), ['from' => \Illuminate\Support\Carbon::parse($from)->addDays($days)->toDateString(), 'page' => null]));
@endphp
<x-layouts.management :title="__('shf::shf.ui.title')" :description="__('shf::shf.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.title')]]">
    <x-nav.time />
    @include('shf::partials_feedback')

    <form method="GET" action="{{ route('shf.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-44"><x-ui.input name="from" type="date" :label="__('shf::shf.ui.from')" :value="$from" /></div>
        <div class="w-32">
            <x-ui.select name="days" :label="__('shf::shf.ui.days')">
                @foreach ([7, 14] as $n)<option value="{{ $n }}" @selected($length === $n)>{{ __('shf::shf.ui.day_count', ['count' => $n]) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('shf::shf.ui.search_placeholder')" /></div>
        @foreach ($selects as $name => [$selected, $options])
            <div class="w-44">
                <x-ui.select :name="$name" :label="__('shf::shf.ui.'.$name)" :placeholder="__('common.ui.all')">
                    @foreach ($options as $id => $label)<option value="{{ $id }}" @selected($selected === (int) $id)>{{ $label }}</option>@endforeach
                </x-ui.select>
            </div>
        @endforeach
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('shf.index', ['from' => $from, 'days' => $length])" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="$shift(-$length)" variant="secondary" size="sm" icon="chevron-left">{{ __('shf::shf.ui.previous_period') }}</x-ui.button>
            <x-ui.button :href="$shift($length)" variant="secondary" size="sm">{{ __('shf::shf.ui.next_period') }}</x-ui.button>
            <p class="text-sm text-muted" aria-live="polite">{{ __('shf::shf.ui.people', ['count' => $employees->total()]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canWrite)<x-ui.button :href="route('shf.bulk', ['from' => $from, 'to' => end($dates)->toDateString(), 'site_id' => $site ?: null])" variant="secondary" icon="squares-plus">{{ __('shf::shf.ui.bulk') }}</x-ui.button>@endif
            @if ($canPublish)<x-ui.button :href="route('shf.publish', ['from' => $from, 'to' => end($dates)->toDateString(), 'site_id' => $site ?: null])" icon="paper-airplane">{{ __('shf::shf.ui.publish') }}</x-ui.button>@endif
        </div>
    </div>

    @if ($employees->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="calendar-days" :title="$filtered ? __('common.ui.empty_no_results_title') : __('shf::shf.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('shf::shf.ui.empty_body')" />
        </x-ui.card>
    @else
        <div class="overflow-x-auto rounded-card bg-white shadow-soft">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('shf::shf.ui.title') }}</caption>
                <thead>
                    <tr class="border-b border-line text-left">
                        <th scope="col" class="sticky left-0 z-10 min-w-52 bg-white p-3">{{ __('shf::shf.ui.employee') }}</th>
                        @foreach ($dates as $d)<th scope="col" class="min-w-32 p-2 font-semibold tabular-nums">{{ DateText::weekday($d) }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($employees as $employee)
                        @php $own = $placements->get($employee->id, collect()); @endphp
                        <tr class="border-b border-line align-top last:border-0">
                            <th scope="row" class="sticky left-0 z-10 bg-white p-3 text-left font-normal">
                                <span class="block font-semibold break-words">{{ $employee->full_name }}</span>
                                <code class="text-xs text-muted">{{ $employee->employee_number }}</code>
                                @foreach ($own->unique('site_id') as $p)<span class="block text-xs text-muted">{{ $p->site->name }} · {{ $p->site->timezoneLabel() }}</span>@endforeach
                            </th>
                            @foreach ($dates as $d)
                                @php
                                    $date = $d->toDateString();
                                    $cell = $entries->get($employee->id.':'.$date, collect());
                                    $open = $cell->first(fn ($e) => $e->state !== 'published');
                                    $shown = $open ?? $cell->first();
                                    $placed = $own->contains(fn ($p) => $p->start_date->toDateString() <= $date && $p->end_date->toDateString() >= $date);
                                @endphp
                                <td class="p-1">
                                    @if ($placed || $shown)
                                        <a href="{{ route('shf.entry', ['employee' => $employee->id, 'date' => $date]) }}" class="flex min-h-16 min-w-28 flex-col gap-0.5 rounded-control p-2 hover:bg-light"
                                           aria-label="{{ __('shf::shf.ui.cell_label', ['name' => $employee->full_name, 'date' => DateText::date($date)]) }}">
                                            @if (($leaveDays ?? collect())->has($employee->id.':'.$date))<span class="inline-flex items-center gap-1 self-start rounded-pill bg-pending-bg px-2 py-0.5 text-xs font-semibold text-pending"><x-ui.icon name="sun" class="size-3.5" />{{ __('lev::lev.ui.on_leave') }}</span>@endif
                                            @if ($shown)
                                                @include('shf::summary', ['entry' => $shown])
                                                <span>@include('shf::state', ['state' => $shown->state])</span>
                                                @if ($problems->has($shown->id))<span class="inline-flex items-center gap-1 text-xs font-semibold text-danger"><x-ui.icon name="exclamation-triangle" class="size-3.5" />{{ __('shf::shf.ui.has_conflict') }}</span>@endif
                                            @else
                                                <span class="text-xs text-muted">{{ __('shf::shf.ui.unscheduled') }}</span>
                                            @endif
                                        </a>
                                    @else
                                        <span class="flex min-h-16 min-w-28 items-center p-2 text-xs text-muted">{{ __('shf::shf.ui.not_placed') }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($employees->hasPages())
            <div class="mt-3 flex items-center justify-between text-sm">
                <x-ui.button :href="$employees->previousPageUrl()" :disabled="$employees->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $employees->currentPage(), 'last' => $employees->lastPage()]) }}</span>
                <x-ui.button :href="$employees->nextPageUrl()" :disabled="! $employees->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
            </div>
        @endif
    @endif
</x-layouts.management>
