@php use App\Modules\Kpi\KpiText; use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="KpiText::period($review->period_start)">
    <div class="grid grid-cols-2 gap-2">
        <div class="rounded-card bg-white p-4 shadow-soft"><p class="text-sm text-muted">{{ __('per::per.ui.kpi_total') }}</p><p class="font-display text-2xl font-bold tabular-nums break-words" data-kpi-total>{{ KpiText::score($result['kpi_total']) }}</p></div>
        <div class="rounded-card bg-white p-4 shadow-soft"><p class="text-sm text-muted">{{ __('per::per.ui.manual_score') }}</p><p class="font-display text-2xl font-bold tabular-nums break-words" data-manual-score>{{ KpiText::value($result['manual_score']) }}</p></div>
    </div>
    <dl class="mt-3 space-y-3 rounded-card bg-white p-4 text-sm shadow-soft">
        @foreach (['reason' => $result['manual_reason'], 'feedback' => $result['feedback'], 'improvement_plan' => $result['improvement_plan']] as $key => $text)
            <div><dt class="text-muted">{{ __($key === 'feedback' ? 'per::per.ui.feedback' : 'per::per.ui.'.$key) }}</dt><dd class="whitespace-pre-line break-words">{{ $text ?? __('per::per.ui.none') }}</dd></div>
        @endforeach
    </dl>
    <ul class="mt-3 space-y-2">
        @foreach ($result['lines'] as $line)
            <li class="rounded-card bg-white p-4 text-sm shadow-soft">
                <p class="font-semibold break-words">{{ $line['name'] }}@if ($line['unit']) <span class="font-normal text-muted">({{ $line['unit'] }})</span>@endif</p>
                <dl class="mt-2 grid grid-cols-2 gap-2 tabular-nums">
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.target') }}</dt><dd class="font-semibold break-words">{{ KpiText::value($line['target']) }}</dd></div>
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.actual') }}</dt><dd class="font-semibold break-words">{{ KpiText::value($line['actual']) }}</dd></div>
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.weight') }}</dt><dd class="font-semibold">{{ KpiText::value($line['weight']) }}</dd></div>
                    <div><dt class="text-muted">{{ __('kpi::kpi.ui.score') }}</dt><dd class="font-display text-lg font-bold">{{ KpiText::score($line['score']) }}</dd></div>
                </dl>
                @if ($line['adjusted'])<p class="mt-1 text-muted">{{ __('per::per.ui.adjusted') }}</p>@endif
            </li>
        @endforeach
    </ul>
    <p class="mt-3 text-sm text-muted tabular-nums">{{ __('per::per.ui.published_at', ['date' => DateText::date($result['published_at'])]) }}</p>
    <x-ui.button :href="route('per.mine')" variant="secondary" icon="chevron-left" class="mt-2 w-full justify-center">{{ __('per::per.ui.back') }}</x-ui.button>
</x-layouts.employee>
