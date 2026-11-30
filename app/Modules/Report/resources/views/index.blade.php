@php
    use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str;
    $money = ['gross', 'deductions', 'net'];
    $show = fn (string $column, mixed $value) => $value === null ? __('common.ui.unavailable') : (in_array($column, $money, true) ? Number::currency((float) $value, 'IDR', precision: 0) : ($column === 'fulfillment' ? $value.'%' : $value));
@endphp
<x-layouts.management :title="__('rpt::rpt.ui.title')" :description="__('rpt::rpt.ui.description')" :breadcrumbs="[['label' => __('rpt::rpt.ui.title'), 'href' => route('rpt.index')]]">
    @include('rpt::feedback')
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('rpt::rpt.ui.type') }}">
        @foreach ($types as $t)<x-ui.button :href="route('rpt.index', ['type' => $t])" :variant="$type === $t ? 'primary' : 'secondary'">{{ __('rpt::rpt.type.'.$t) }}</x-ui.button>@endforeach
    </nav>
    @if ($type === '')
        <x-ui.card class="mb-4"><x-ui.empty-state icon="chart-bar" :title="__('rpt::rpt.ui.choose_title')" :description="__('rpt::rpt.ui.choose_body')" /></x-ui.card>
    @else
        <form method="GET" action="{{ route('rpt.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
            <input type="hidden" name="type" value="{{ $type }}">
            @if ($type === 'payroll')
                <div class="w-64"><x-ui.select name="period" :label="__('rpt::rpt.ui.period')" :placeholder="__('common.ui.choose')">@foreach ($periods as $p)<option value="{{ $p->id }}" @selected($filters['period'] === $p->id)>{{ $p->code }}</option>@endforeach</x-ui.select></div>
            @else
                @if ($type === 'workforce')<div class="w-44"><x-ui.input name="date" type="date" :label="__('rpt::rpt.ui.date')" :value="$filters['date']" /></div>
                @else<div class="w-44"><x-ui.input name="from" type="date" :label="__('rpt::rpt.ui.from')" :value="$filters['from']" /></div><div class="w-44"><x-ui.input name="to" type="date" :label="__('rpt::rpt.ui.to')" :value="$filters['to']" /></div>@endif
                <div class="w-44"><x-ui.select name="group" :label="__('rpt::rpt.ui.group')" :placeholder="__('common.ui.all')">@foreach (\App\Modules\Project\Models\ServiceType::GROUPS as $g)<option value="{{ $g }}" @selected($filters['group'] === $g)>{{ __('pro::pro.groups.'.$g) }}</option>@endforeach</x-ui.select></div>
                @foreach (['project', 'site'] as $key)<div class="w-48"><x-ui.select :name="$key" :label="__('rpt::rpt.ui.'.$key)" :placeholder="__('common.ui.all')">@foreach ($options[$key] as $id => $label)<option value="{{ $id }}" @selected($filters[$key] === $id)>{{ $label }}</option>@endforeach</x-ui.select></div>@endforeach
            @endif
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('rpt::rpt.ui.preview') }}</x-ui.button>
            <x-ui.button :href="route('rpt.index', ['type' => $type])" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
        </form>
        @if ($report)
            <p class="mb-2 text-sm text-muted">{{ __('rpt::rpt.definition.'.$type) }} {{ __('rpt::rpt.ui.generated', ['time' => DateText::dateTime(now())]) }}</p>
            <dl class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($report['summary'] as $key => $value)
                    <div class="rounded-card bg-white p-4 shadow-soft" data-summary="{{ $key }}" data-value="{{ $value }}"><dt class="text-sm text-muted">{{ __('rpt::rpt.column.'.$key) }}</dt><dd class="font-display text-xl font-extrabold tabular-nums break-words">{{ $show($key, $value) }}</dd></div>
                @endforeach
            </dl>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-muted">{{ __('rpt::rpt.ui.rows', ['shown' => $preview->count(), 'total' => $report['rows']->count()]) }}</p>
                @if ($canExport)
                    <form method="POST" action="{{ route('rpt.export') }}">@csrf<input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="key" value="{{ Str::uuid() }}">
                        @foreach ($filters as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <x-ui.button type="submit" icon="arrow-down-tray">{{ __('rpt::rpt.ui.export') }}</x-ui.button></form>
                @endif
            </div>
            <x-ui.card :padded="false" class="mb-4">
                @if ($preview->isEmpty())
                    <x-ui.empty-state icon="magnifying-glass" :title="__('common.ui.empty_no_results_title')" :description="__('common.ui.empty_no_results_body')" />
                @else
                    <div class="overflow-x-auto"><table class="w-full text-sm tabular-nums">
                        <thead><tr class="border-b border-field/40 text-left text-muted">@foreach ($report['columns'] as $c)<th scope="col" class="p-3 font-semibold">{{ __('rpt::rpt.column.'.$c) }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($preview as $row)<tr class="border-b border-field/20">@foreach ($report['columns'] as $c)<td class="p-3 break-words">{{ $show($c, $row[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                @endif
            </x-ui.card>
        @endif
    @endif
    @if ($canExport)
        <section aria-labelledby="my-exports"><h2 id="my-exports" class="mb-2 font-display text-lg font-bold">{{ __('rpt::rpt.ui.my_exports') }}</h2>
            <ul class="space-y-2">
                @forelse ($exports as $e)
                    @php $state = $e->status === 'ready' && ! $e->isDownloadable() ? 'expired' : $e->status; @endphp
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                        <span class="min-w-0"><span class="block font-semibold">{{ __('rpt::rpt.type.'.$e->type) }} · TRX-{{ $e->id }}</span><span class="text-muted tabular-nums">{{ DateText::dateTime($e->created_at) }}@if ($e->row_count !== null) · {{ __('rpt::rpt.ui.row_count', ['count' => $e->row_count]) }}@endif</span></span>
                        <span class="flex items-center gap-2">@include('rpt::status', ['status' => $state])@if ($e->isDownloadable())<x-ui.button :href="route('rpt.download', $e)" variant="secondary" size="sm" icon="arrow-down-tray">{{ __('rpt::rpt.ui.download') }}</x-ui.button>@endif</span>
                    </li>
                @empty
                    <li class="rounded-card bg-white p-4 text-sm text-muted shadow-soft">{{ __('rpt::rpt.ui.no_exports') }}</li>
                @endforelse
            </ul>
        </section>
    @endif
</x-layouts.management>
