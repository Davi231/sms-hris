{{-- Isian lowongan. $vacancy (atau null), $max = sisa jumlah. --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-ui.input name="title" :label="__('ats::ats.ui.job_title')" :value="old('title', $vacancy?->title)" :required="true" maxlength="150" />
    <x-ui.input name="location" :label="__('ats::ats.ui.location')" :value="old('location', $vacancy?->location)" :required="true" maxlength="150" :hint="__('ats::ats.ui.location_hint')" />
    <x-ui.input name="quantity" type="number" min="1" :label="__('ats::ats.ui.quantity')" :value="old('quantity', $vacancy?->quantity ?? 1)" :required="true" :hint="$max === null ? null : __('ats::ats.ui.quantity_hint', ['max' => $max])" />
    <div class="grid grid-cols-2 gap-3">
        <x-ui.input name="opens_on" type="date" :label="__('ats::ats.ui.opens_on')" :value="old('opens_on', $vacancy?->opens_on->toDateString() ?? $today)" :required="true" />
        <x-ui.input name="closes_on" type="date" :label="__('ats::ats.ui.closes_on')" :value="old('closes_on', $vacancy?->closes_on->toDateString())" :required="true" />
    </div>
    @foreach (['description', 'requirements'] as $name)
        <div class="sm:col-span-2">
            <x-ui.field :label="__('ats::ats.ui.'.$name)" :id="$name" :required="true" :error="$errors->first($name) ?: null">
                <textarea id="{{ $name }}" name="{{ $name }}" rows="5" required maxlength="5000" class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft hover:border-royal sm:text-sm">{{ old($name, $vacancy?->{$name}) }}</textarea>
            </x-ui.field>
        </div>
    @endforeach
</div>
