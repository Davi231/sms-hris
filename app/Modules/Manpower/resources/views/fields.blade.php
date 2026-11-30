{{-- Isian permintaan baru atau perubahan draf. $current: permintaan yang diubah (null = baru). --}}
<div class="sm:col-span-2">
    <x-ui.select name="slot" :label="__('man::man.ui.destination')" :required="true" :placeholder="__('common.ui.choose')">
        @foreach ($destinations as $key => $label)<option value="{{ $key }}" @selected(old('slot', $current ? $current->project_id.':'.($current->site_id ?? 0) : null) === $key)>{{ $label }}</option>@endforeach
    </x-ui.select>
</div>
<x-ui.select name="position_id" :label="__('man::man.ui.position')" :required="true" :placeholder="__('common.ui.choose')">
    @foreach ($positions as $p)<option value="{{ $p->position_id }}" @selected((int) old('position_id', $current?->position_id) === $p->position_id)>{{ $p->name }}</option>@endforeach
</x-ui.select>
<x-ui.input name="quantity" type="number" min="1" :label="__('man::man.ui.quantity')" :value="old('quantity', $current?->quantity)" :required="true" />
<x-ui.input name="target_date" type="date" :label="__('man::man.ui.target_date')" :value="old('target_date', $current?->target_date->toDateString())" :required="true" />
<x-ui.input name="reason" :label="__('man::man.ui.reason')" :value="old('reason', $current?->reason)" :required="true" />
@if ($canOverfill)
    <div class="sm:col-span-2"><x-ui.input name="overfill_reason" :label="__('man::man.ui.overfill_reason')" :value="old('overfill_reason', $current?->overfill_reason)" :hint="__('man::man.ui.overfill_hint')" /></div>
@endif
