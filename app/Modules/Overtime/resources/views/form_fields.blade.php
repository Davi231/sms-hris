{{-- Isian pengajuan (baru dan kirim ulang). $overtime boleh null. --}}
<x-ui.input name="work_date" type="date" :label="__('ovt::ovt.ui.work_date')" :value="old('work_date', $overtime?->work_date->toDateString())" :required="true" />
<div class="grid grid-cols-2 gap-3">
    <x-ui.input name="start_time" type="time" :label="__('ovt::ovt.ui.start_time')" :value="old('start_time', $times['start_time'] ?? null)" :required="true" />
    <x-ui.input name="end_time" type="time" :label="__('ovt::ovt.ui.end_time')" :value="old('end_time', $times['end_time'] ?? null)" :required="true" />
</div>
<p class="text-xs text-muted">{{ __('ovt::ovt.ui.time_hint') }}</p>
<x-ui.input name="reason" :label="__('common.ui.reason')" :value="old('reason', $overtime?->reason)" :required="true" />
