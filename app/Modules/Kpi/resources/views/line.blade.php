@php use App\Modules\Kpi\KpiText; @endphp
{{-- Satu baris hasil tersimpan. $line dari kpi_results.lines. --}}
<li class="border-b border-line py-3 text-sm last:border-0" data-line="{{ $line['key'] }}">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <p class="min-w-0 font-semibold break-words">{{ $line['name'] }}@if ($line['unit']) <span class="font-normal text-muted">({{ $line['unit'] }})</span>@endif</p>
        <p class="shrink-0 tabular-nums">{{ __('kpi::kpi.ui.score') }}: <strong>{{ KpiText::score($line['score']) }}</strong></p>
    </div>
    <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1 tabular-nums">
        <div class="flex gap-1"><dt class="text-muted">{{ __('kpi::kpi.ui.weight') }}</dt><dd>{{ KpiText::value($line['weight']) }}</dd></div>
        <div class="flex gap-1"><dt class="text-muted">{{ __('kpi::kpi.ui.target') }}</dt><dd>{{ KpiText::value($line['target']) }}</dd></div>
        <div class="flex gap-1"><dt class="text-muted">{{ __('kpi::kpi.ui.actual') }}</dt><dd>{{ KpiText::value($line['actual']) }}</dd></div>
        <div class="flex gap-1"><dt class="text-muted">{{ __('kpi::kpi.ui.source') }}</dt><dd>{{ __('kpi::kpi.source.'.$line['source']) }} · {{ __('kpi::kpi.direction.'.$line['direction']) }}</dd></div>
    </dl>
    @if ($line['reason'])<p class="mt-1 font-semibold">{{ __('kpi::kpi.reasons.'.$line['reason']) }}</p>@endif
    @if (isset($line['detail']['approved']))<p class="mt-1 text-muted tabular-nums">{{ __('kpi::kpi.ui.reports_used', ['approved' => $line['detail']['approved'], 'pending' => $line['detail']['pending']]) }}</p>@endif
    @if (isset($line['detail']['present']))<p class="mt-1 text-muted tabular-nums">{{ __('kpi::kpi.ui.attendance_used', $line['detail']) }}</p>@endif
    @if ($line['manual'])<p class="mt-1 text-muted break-words">{{ __('kpi::kpi.ui.manual_note', ['note' => $line['manual']['note']]) }}</p>@endif
    @if ($line['override'])<p class="mt-1 break-words">{{ __('kpi::kpi.ui.overridden', ['note' => $line['override']['note']]) }}</p>@endif
</li>
