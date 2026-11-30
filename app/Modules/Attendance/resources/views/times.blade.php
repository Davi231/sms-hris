{{-- Jam jadwal dan jam tercatat menurut zona site. $record boleh null (hanya jadwal). --}}
@php
    use App\Support\Locale\DateText;
    use App\Modules\Site\Models\Site;
    $zone = $record?->timezone ?? $shift?->timezone;
    $show = fn ($at) => $at ? DateText::clock($at->copy()->setTimezone($zone)) : '–';
    $start = $record?->scheduled_start ?? $shift?->starts_at;
    $end = $record?->scheduled_end ?? $shift?->ends_at;
@endphp
<span class="inline-flex flex-wrap items-baseline gap-x-2">
@if ($start)<span class="text-muted tabular-nums">{{ __('att::att.ui.scheduled', ['start' => $show($start), 'end' => $show($end)]) }}</span>@endif
@if ($record)<span class="tabular-nums">{{ __('att::att.ui.recorded', ['in' => $show($record->clock_in_at), 'out' => $show($record->clock_out_at)]) }}</span>@endif
<span class="text-xs text-muted">{{ Site::TIMEZONES[$zone] ?? $zone }}</span>
</span>
