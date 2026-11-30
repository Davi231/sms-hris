@php use App\Modules\Kpi\KpiText; use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="KpiText::period($assessment->period_start)">
    <div class="rounded-card bg-white p-4 shadow-soft">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-display text-base font-bold break-words">{{ $assessment->templateVersion->name }}</h2>@include('kpi::status', ['status' => $assessment->getAttribute('status')])</div>
        @include('per::kpi_link')
    </div>
    <ul class="mt-3 space-y-2">
        @foreach ($assessment->templateVersion->indicators as $i)
            @php $target = $targets[$i->id] ?? null; @endphp
            <li class="rounded-card bg-white p-4 text-sm shadow-soft" data-indicator="{{ $i->key }}">
                <p class="font-semibold break-words">{{ $i->name }}@if ($i->unit) <span class="font-normal text-muted">({{ $i->unit }})</span>@endif</p>
                <dl class="mt-2 grid grid-cols-2 gap-2 tabular-nums">
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.target') }}</dt><dd class="font-display text-lg font-bold break-words">{{ KpiText::value($target?->value) }}</dd></div>
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.weight') }}</dt><dd class="font-display text-lg font-bold">{{ KpiText::value($i->weight) }}</dd></div>
                </dl>
                <p class="mt-2 text-muted break-words">{{ __('kpi::kpi.direction.'.$i->direction) }} · {{ __('kpi::kpi.source.'.$i->source) }}</p>
                @if ($target)<p class="text-muted tabular-nums">{{ __('kpi::kpi.ui.effective_from') }}: {{ DateText::date($target->effective_from) }}</p>@endif
            </li>
        @endforeach
    </ul>
    <x-ui.button :href="route('kpi.mine')" variant="secondary" icon="chevron-left" class="mt-4 w-full justify-center">{{ __('kpi::kpi.ui.back') }}</x-ui.button>
</x-layouts.employee>
