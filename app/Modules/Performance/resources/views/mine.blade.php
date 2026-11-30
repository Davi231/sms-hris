@php use App\Modules\Kpi\KpiText; use App\Support\Locale\DateText; @endphp
{{-- UI-PER-01 portal Employee: hanya hasil terbit milik sendiri. --}}
<x-layouts.employee :title="__('per::per.ui.mine_title')">
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('per::per.ui.unlinked_title')" :description="__('per::per.ui.unlinked_body')" /></x-ui.card>
    @else
        <ul class="space-y-2">
            @forelse ($rows as $row)
                <li><a href="{{ route('per.mine.show', $row['review']) }}" class="block min-h-11 rounded-card bg-white p-4 text-sm shadow-soft">
                    <span class="block font-display text-base font-bold">{{ KpiText::period($row['review']->period_start) }}</span>
                    <span class="mt-1 block tabular-nums">{{ __('per::per.ui.kpi_total') }}: <strong>{{ KpiText::score($row['version']->kpi_total) }}</strong> · {{ __('per::per.ui.manual_score') }}: <strong>{{ KpiText::value($row['version']->manual_score) }}</strong></span>
                    <span class="mt-0.5 block text-muted tabular-nums">{{ __('per::per.ui.published_at', ['date' => DateText::date($row['version']->published_at)]) }}</span></a></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="chart-bar-square" :title="__('per::per.ui.mine_empty_title')" :description="__('per::per.ui.mine_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
