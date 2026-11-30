@php
    use Illuminate\Support\Str;
    $tabs = ['units' => 'org::org.ui.tab_units', 'positions' => 'org::org.ui.tab_positions', 'supervisors' => 'org::org.ui.tab_supervisors', 'chart' => 'org::org.ui.tab_chart'];
    $filtered = $search !== '' || $type !== '' || $state !== '' || $unitFilter !== 0;
@endphp
<x-layouts.management :title="__('org::org.ui.title')" :description="__('org::org.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.people_organization')], ['label' => __('org::org.ui.title')]]">
    <x-nav.people />
    @include('org::partials_feedback')

    <nav aria-label="{{ __('org::org.ui.title') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('org.index', ['tab' => $key, 'on' => $on->toDateString()]) }}" @if ($tab === $key) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($label) }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('org.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="w-44"><x-ui.input name="on" type="date" :label="__('org::org.ui.on_date')" :value="$on->toDateString()" /></div>
        @if ($tab !== 'chart')
            <div class="min-w-40 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('org::org.ui.search_placeholder')" /></div>
            <div class="w-40">
                <x-ui.select name="state" :label="__('org::org.ui.state')" :placeholder="__('common.ui.all')">
                    @foreach (['active', 'inactive', 'pending'] as $s)<option value="{{ $s }}" @selected($state === $s)>{{ __('org::org.status.'.$s) }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        @if ($tab === 'units')
            <div class="w-44">
                <x-ui.select name="type" :label="__('org::org.ui.type')" :placeholder="__('common.ui.all')">
                    @foreach (['department', 'service_group'] as $t)<option value="{{ $t }}" @selected($type === $t)>{{ __('org::org.types.'.$t) }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        @if (in_array($tab, ['units', 'positions'], true))
            <div class="w-48">
                <x-ui.select name="unit" :label="__($tab === 'units' ? 'org::org.ui.parent' : 'org::org.ui.unit')" :placeholder="__('common.ui.all')">
                    @foreach ($parents as $p)<option value="{{ $p->unit_id }}" @selected($unitFilter === $p->unit_id)>{{ $p->name }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered || $on->toDateString() !== \App\Support\Time\BusinessDate::today())<x-ui.button :href="route('org.index', ['tab' => $tab])" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @if ($tab === 'units')
                @forelse ($rows as $r)
                    @php $name = $r['live']?->name ?? $r['open']?->name; @endphp
                    <x-ui.card :padded="false">
                        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-display text-base font-bold break-words">{{ $name }}</h2>
                                    @include('org::status', ['status' => $r['state']])
                                    @if ($r['open'])@include('org::status', ['status' => $r['open']->status])@endif
                                </div>
                                <p class="mt-0.5 text-muted"><code class="text-xs">{{ $r['unit']->code }}</code> · {{ __('org::org.types.'.$r['unit']->type) }}@if ($r['parent']) · {{ __('org::org.ui.parent') }}: {{ $r['parent'] }}@endif</p>
                            </div>
                            <x-ui.button :href="route('org.units.show', $r['unit'])" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('org::org.ui.open') }}</x-ui.button>
                        </div>
                    </x-ui.card>
                @empty
                    <x-ui.card>
                        <x-ui.empty-state icon="building-office-2" :title="$filtered ? __('common.ui.empty_no_results_title') : __('org::org.ui.empty_units_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('org::org.ui.empty_units_body')" />
                    </x-ui.card>
                @endforelse
            @elseif ($tab === 'positions')
                @forelse ($rows as $r)
                    @php $p = $r['live'] ?? $r['open']; @endphp
                    <x-ui.card :padded="false">
                        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-display text-base font-bold break-words">{{ $p->name }}</h2>
                                    @include('org::status', ['status' => $r['state']])
                                    @if ($r['open'])@include('org::status', ['status' => $r['open']->status])@endif
                                </div>
                                <p class="mt-0.5 text-muted"><code class="text-xs">{{ $r['position']->code }}</code> · {{ __('org::org.ui.unit') }}: {{ $unitNames[$p->unit_id] ?? '–' }} · {{ __('org::org.ui.level') }} {{ $p->level }}</p>
                            </div>
                            <x-ui.button :href="route('org.positions.show', $r['position'])" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('org::org.ui.open') }}</x-ui.button>
                        </div>
                    </x-ui.card>
                @empty
                    <x-ui.card>
                        <x-ui.empty-state icon="identification" :title="$filtered ? __('common.ui.empty_no_results_title') : __('org::org.ui.empty_positions_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('org::org.ui.empty_positions_body')" />
                    </x-ui.card>
                @endforelse
            @elseif ($tab === 'supervisors')
                @forelse ($rows as $r)
                    <x-ui.card :padded="false">
                        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 text-sm">
                                <h2 class="font-display text-base font-bold break-words">{{ $r['subject']?->name }}</h2>
                                <p class="mt-0.5 text-muted">{{ __('org::org.ui.supervisor') }}: <strong class="text-navy">{{ $r['current']?->name ?? __('org::org.ui.no_supervisor') }}</strong></p>
                                @foreach ($r['links']->take(3) as $l)
                                    <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted"><span class="tabular-nums">{{ \App\Support\Locale\DateText::date($l->effective_from) }}</span> {{ $l->supervisor?->name ?? __('org::org.ui.no_supervisor') }} @include('org::status', ['status' => $l->status])
                                        @if (in_array($l->status, ['draft', 'returned'], true) && App\Support\Scope\Access::allows('ORG.submit', $l))
                                            <form method="POST" action="{{ route('org.submit', ['supervisor', $l->id]) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                                                <x-ui.button type="submit" size="sm" icon="paper-airplane">{{ __('org::org.ui.submit') }}</x-ui.button></form>
                                        @endif
                                    </p>
                                @endforeach
                            </div>
                        </div>
                    </x-ui.card>
                @empty
                    <x-ui.card><x-ui.empty-state icon="users" :title="$search !== '' ? __('common.ui.empty_no_results_title') : __('org::org.ui.empty_supervisors_title')" :description="$search !== '' ? __('common.ui.empty_no_results_body') : __('org::org.ui.empty_supervisors_body')" /></x-ui.card>
                @endforelse
            @else
                <x-ui.card :title="__('org::org.ui.chart_on', ['date' => \App\Support\Locale\DateText::date($on)])">
                    @if ($tree === [])
                        <x-ui.empty-state icon="building-office-2" :title="__('org::org.ui.empty_chart_title')" :description="__('org::org.ui.empty_chart_body')" />
                    @else
                        <x-ui.tree :nodes="$tree" :label="__('org::org.ui.tab_chart')" />
                    @endif
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($tab === 'units' && $canCreate)
                <x-ui.card :title="__('org::org.ui.add_unit')">
                    <form method="POST" action="{{ route('org.units.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('org::org.ui.code')" :value="old('code')" :required="true" :hint="__('org::org.ui.code_hint')" />
                        <x-ui.input name="name" :label="__('org::org.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.select name="type" :label="__('org::org.ui.type')" :required="true">
                            @foreach (['department', 'service_group'] as $t)<option value="{{ $t }}" @selected(old('type') === $t)>{{ __('org::org.types.'.$t) }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.select name="parent_unit_id" :label="__('org::org.ui.parent')" :placeholder="__('org::org.ui.no_parent')">
                            @foreach ($parents as $p)<option value="{{ $p->unit_id }}" @selected((int) old('parent_unit_id') === $p->unit_id)>{{ $p->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="effective_from" type="date" :label="__('org::org.ui.effective_from')" :value="old('effective_from', \App\Support\Time\BusinessDate::today())" :required="true" />
                        <x-ui.button type="submit" icon="plus">{{ __('org::org.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @elseif ($tab === 'positions' && $canCreate)
                <x-ui.card :title="__('org::org.ui.add_position')">
                    <form method="POST" action="{{ route('org.positions.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('org::org.ui.code')" :value="old('code')" :required="true" :hint="__('org::org.ui.code_hint')" />
                        <x-ui.input name="name" :label="__('org::org.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.select name="unit_id" :label="__('org::org.ui.unit')" :required="true">
                            @foreach ($parents as $p)<option value="{{ $p->unit_id }}" @selected((int) old('unit_id') === $p->unit_id)>{{ $p->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="level" type="number" :label="__('org::org.ui.level')" :value="old('level', 1)" :required="true" :hint="__('org::org.ui.level_hint')" />
                        <x-ui.input name="effective_from" type="date" :label="__('org::org.ui.effective_from')" :value="old('effective_from', \App\Support\Time\BusinessDate::today())" :required="true" />
                        <x-ui.button type="submit" icon="plus">{{ __('org::org.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @elseif ($tab === 'supervisors' && $canUpdate)
                <x-ui.card :title="__('org::org.ui.add_supervisor')">
                    <form method="POST" action="{{ route('org.supervisors.store') }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ $supervisorVersion }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="subject_email" type="email" :label="__('org::org.ui.subject_email')" :value="old('subject_email')" :required="true" />
                        <x-ui.input name="supervisor_email" type="email" :label="__('org::org.ui.supervisor_email')" :value="old('supervisor_email')" :hint="__('org::org.ui.supervisor_hint')" />
                        <x-ui.input name="effective_from" type="date" :label="__('org::org.ui.effective_from')" :value="old('effective_from', \App\Support\Time\BusinessDate::today())" :required="true" />
                        <x-ui.input name="reason" :label="__('org::org.ui.reason')" :value="old('reason')" />
                        <p class="text-sm text-muted">{{ __('org::org.ui.cycle_note') }}</p>
                        <x-ui.button type="submit" icon="plus">{{ __('org::org.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('org::org.ui.approval_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
