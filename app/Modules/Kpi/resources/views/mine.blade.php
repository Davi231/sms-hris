@php use App\Modules\Kpi\KpiText; @endphp
{{-- UI-KPI-01 portal Employee. --}}
<x-layouts.employee :title="__('kpi::kpi.ui.mine_title')">
    @include('kpi::feedback')
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('kpi::kpi.ui.unlinked_title')" :description="__('kpi::kpi.ui.unlinked_body')" /></x-ui.card>
    @else
        @include('per::mine_link')
        <ul class="space-y-2">
            @forelse ($rows as $r)
                <li><a href="{{ route('kpi.mine.show', $r) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                    <span class="min-w-0"><span class="block font-display text-base font-bold">{{ KpiText::period($r->period_start) }}</span><span class="text-muted break-words">{{ $r->templateVersion->name }} · {{ trans_choice('kpi::kpi.ui.indicator_count', $r->templateVersion->indicators->count(), ['count' => $r->templateVersion->indicators->count()]) }}</span></span>
                    @include('kpi::status', ['status' => $r->getAttribute('status')])</a></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="chart-bar-square" :title="__('kpi::kpi.ui.mine_empty_title')" :description="__('kpi::kpi.ui.mine_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
