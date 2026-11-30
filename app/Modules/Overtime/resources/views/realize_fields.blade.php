{{-- Realisasi: dari absensi bila mencakup; bila tidak, jam sebenarnya dan bukti. --}}
@if ($measured !== null)
    <p class="text-sm font-semibold">{{ __('ovt::ovt.ui.from_attendance', ['counted' => $measured['counted'], 'excess' => $measured['excess']]) }}</p>
@else
    <p class="text-sm text-muted">{{ __('ovt::ovt.ui.manual_hint') }}</p>
    <div class="grid grid-cols-2 gap-3">
        <x-ui.input name="start_time" type="time" :label="__('ovt::ovt.ui.actual_start')" :value="old('start_time')" :required="true" />
        <x-ui.input name="end_time" type="time" :label="__('ovt::ovt.ui.actual_end')" :value="old('end_time')" :required="true" />
    </div>
    <x-ui.input name="evidence" type="file" accept="image/*,.pdf" :label="__('ovt::ovt.ui.evidence')" :hint="__('ovt::ovt.ui.evidence_hint')" />
@endif
<x-ui.input name="note" :label="__('ovt::ovt.ui.note')" :value="old('note')" />
