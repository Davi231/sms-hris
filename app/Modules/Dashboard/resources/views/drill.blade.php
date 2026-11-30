@php use App\Support\Locale\DateText; $query = array_filter($filters, fn ($v) => $v !== null && $v !== ''); @endphp
<x-layouts.management :title="__('dash::dash.metric.'.$metric)" :description="__('dash::dash.ui.as_of', ['date' => DateText::date($filters['date'])])"
    :breadcrumbs="[['label' => __('common.nav.management.dashboard'), 'href' => route('management.home', $query)], ['label' => __('dash::dash.metric.'.$metric)]]">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" data-total="{{ $rows->total() }}">{{ __('dash::dash.ui.result_count', ['count' => $rows->total()]) }}</p>
        @if ($canExport)<x-ui.button :href="route('dash.export', ['metric' => $metric] + $query)" variant="secondary" icon="arrow-down-tray">{{ __('dash::dash.ui.export') }}</x-ui.button>@endif
    </div>
    <x-ui.card :padded="false">
        @if ($cells->isEmpty())
            <x-ui.empty-state icon="magnifying-glass" :title="__('common.ui.empty_no_results_title')" :description="__('common.ui.empty_no_results_body')" />
        @else
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="border-b border-field/40 text-left text-muted">@foreach ($columns as $c)<th scope="col" class="p-3 font-semibold">{{ __('dash::dash.column.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($cells as $line)<tr class="border-b border-field/20">@foreach ($line as $value)<td class="p-3 break-words">{{ $value }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
        @endif
    </x-ui.card>
    <div class="mt-3">{{ $rows->links() }}</div>
</x-layouts.management>
