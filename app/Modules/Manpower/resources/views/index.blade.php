@php
    use App\Modules\Manpower\Models\ManpowerRequest;
    use Illuminate\Support\Number;
    $tabs = ['fulfillment' => 'man::man.ui.tab_fulfillment', 'requests' => 'man::man.ui.tab_requests'];
    $reset = route('man.index', ['tab' => $tab]);
@endphp
<x-layouts.management :title="__('man::man.ui.title')" :description="__('man::man.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('man::man.ui.title')]]">
    <x-nav.clients />
    @include('man::partials_feedback')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav aria-label="{{ __('man::man.ui.title') }}" class="flex gap-4 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('man.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($label) }}</a>
            @endforeach
        </nav>
        @if ($canCreate)<x-ui.button :href="route('man.create')" icon="plus">{{ __('man::man.ui.add') }}</x-ui.button>@endif
    </div>

    <form method="GET" action="{{ route('man.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="min-w-48 flex-1">
            <x-ui.select name="project" :label="__('man::man.ui.project')" :placeholder="__('common.ui.all')">
                @foreach ($projectFilter as $id => $name)<option value="{{ $id }}" @selected($project === (int) $id)>{{ $name }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-52">
            <x-ui.select name="position" :label="__('man::man.ui.position')" :placeholder="__('common.ui.all')">
                @foreach ($positionFilter as $id => $name)<option value="{{ $id }}" @selected($position === (int) $id)>{{ $name }}</option>@endforeach
            </x-ui.select>
        </div>
        @if ($tab === 'requests')
            <div class="w-48">
                <x-ui.select name="status" :label="__('man::man.ui.status')" :placeholder="__('common.ui.all')">
                    @foreach (ManpowerRequest::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('man::man.status.'.$s) }}</option>@endforeach
                </x-ui.select>
            </div>
        @else
            <div class="w-44"><x-ui.input name="on" type="date" :label="__('man::man.ui.on_date')" :value="$on" /></div>
        @endif
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="$reset" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <div class="space-y-3">
        @if ($tab === 'requests')
            @forelse ($rows as $r)
                @php $p = $progress[$r->id]; @endphp
                <x-ui.card :padded="false">
                    <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold tabular-nums">{{ $r->number() }}</h2>
                                @include('man::status', ['status' => $p['status']])
                            </div>
                            <p class="mt-0.5 break-words">{{ $positionNames->get($r->position_id, '–') }} · {{ $r->project->name }} · {{ $r->site?->name ?? __('man::man.ui.all_sites') }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ __('man::man.type.'.$r->type) }} · {{ __('man::man.ui.filled_of', ['filled' => $p['filled'], 'required' => $p['required']]) }} · {{ __('man::man.ui.target_date') }} <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($r->target_date) }}</span></p>
                        </div>
                        <x-ui.button :href="route('man.show', $r)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('man::man.ui.open') }}</x-ui.button>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="user-plus" :title="$filtered ? __('common.ui.empty_no_results_title') : __('man::man.ui.requests_empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('man::man.ui.requests_empty_body')" /></x-ui.card>
            @endforelse
        @else
            @php $shown = $rows->getCollection()->filter(fn ($p) => $lines[$p->id]->isNotEmpty()); @endphp
            @forelse ($shown as $p)
                <x-ui.card>
                    <h2 class="font-display text-base font-bold break-words">{{ $p->name }}</h2>
                    <p class="text-xs text-muted break-words">{{ $p->client?->name }}</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[40rem] text-left text-sm">
                            <thead class="text-xs text-muted">
                                <tr>
                                    @foreach (['position', 'site', 'quota', 'filled', 'shortage', 'fulfillment', 'requested'] as $column)
                                        <th scope="col" @class(['py-2 pr-3 font-semibold', 'text-right' => ! in_array($column, ['position', 'site'], true)])>{{ __('man::man.ui.'.$column) }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lines[$p->id] as $l)
                                    <tr class="border-t border-line align-top">
                                        <td class="py-2 pr-3 break-words">{{ $positionNames->get($l['position_id'], '–') }}</td>
                                        <td class="py-2 pr-3 break-words">{{ $l['site_id'] === null ? __('man::man.ui.all_sites') : $siteNames->get($l['site_id'], '–') }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">@if ($l['quota'] === null)<span class="text-muted">{{ __('man::man.ui.no_quota') }}</span>@else{{ $l['quota'] }}@endif</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">{{ $l['filled'] }}@if ($l['overfill'] > 0)<span class="block text-xs text-danger">{{ __('man::man.ui.over_by', ['count' => $l['overfill']]) }}</span>@endif</td>
                                        <td class="py-2 pr-3 text-right font-semibold tabular-nums">{{ $l['shortage'] ?? '–' }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums">
                                            @if ($l['state'] === 'mixed')<span class="text-muted">{{ __('man::man.ui.mixed') }}</span>
                                            @elseif ($l['state'] === 'no_quota')<span class="text-muted">–</span>
                                            @elseif ($l['fulfillment'] === null){{ __('man::man.ui.na') }}
                                            @else{{ Number::percentage($l['fulfillment'], maxPrecision: 1) }}@endif
                                        </td>
                                        <td class="py-2 text-right tabular-nums">{{ $l['requested'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="user-group" :title="$filtered ? __('common.ui.empty_no_results_title') : __('man::man.ui.fulfillment_empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('man::man.ui.fulfillment_empty_body')" /></x-ui.card>
            @endforelse
        @endif

        @if ($rows->hasPages())
            <div class="flex items-center justify-between text-sm">
                <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
            </div>
        @endif
    </div>
</x-layouts.management>
