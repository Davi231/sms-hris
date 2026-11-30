@php use App\Modules\Kpi\KpiText; @endphp
<div class="min-w-0">
    <p class="font-semibold break-words">{{ $i->name }}@if ($i->unit) <span class="font-normal text-muted">({{ $i->unit }})</span>@endif</p>
    <p class="text-muted break-words tabular-nums">{{ KpiText::value($i->weight) }}% · {{ __('kpi::kpi.direction.'.$i->direction) }} · {{ __('kpi::kpi.source.'.$i->source) }}@if ($i->formTemplate) · {{ $i->formTemplate->code }}@if ($i->field_key) → {{ $i->field_key }}@endif @endif</p>
</div>
