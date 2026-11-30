<x-layouts.management :title="__('lev::lev.ui.recap')" :description="__('lev::lev.ui.recap_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.recap')]]">
    <x-nav.time /><x-nav.leave />
    <form method="GET" action="{{ route('lev.recap') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-44"><x-ui.input name="from" type="date" :label="__('lev::lev.ui.start')" :value="$from" /></div>
        <div class="w-44"><x-ui.input name="to" type="date" :label="__('lev::lev.ui.end')" :value="$to" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
    </form>
    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty-state icon="chart-bar" :title="__('lev::lev.ui.recap_empty')" :description="__('lev::lev.ui.recap_description')" /></x-ui.card>
    @else
        <div class="overflow-x-auto rounded-card bg-white shadow-soft">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('lev::lev.ui.recap') }}</caption>
                <thead><tr class="border-b border-line text-left"><th scope="col" class="p-3">{{ __('lev::lev.ui.employee') }}</th><th scope="col" class="p-3">{{ __('lev::lev.ui.type') }}</th><th scope="col" class="p-3">{{ __('lev::lev.flag.is_paid') }}</th><th scope="col" class="p-3 text-right">{{ __('lev::lev.ui.days') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr class="border-b border-line last:border-0"><th scope="row" class="p-3 text-left font-normal"><span class="block font-semibold break-words">{{ $row['employee']->full_name }}</span><code class="text-xs text-muted">{{ $row['employee']->employee_number }}</code></th>
                        <td class="p-3"><code class="text-xs">{{ $row['type']->code }}</code> {{ $row['type']->name }}</td><td class="p-3">{{ __($row['type']->is_paid ? 'lev::lev.ui.yes' : 'lev::lev.ui.no') }}</td><td class="p-3 text-right tabular-nums">{{ $row['days'] }}</td></tr>
                @endforeach</tbody>
            </table>
        </div>
    @endif
</x-layouts.management>
