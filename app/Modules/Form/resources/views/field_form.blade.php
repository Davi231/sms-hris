@php use App\Modules\Form\Enums\FieldType; $type = old('type', $field?->type->value ?? 'text'); @endphp
{{-- Isian satu field (tambah dan ubah). Tanpa JavaScript semua isian tampil; server hanya memakai yang sesuai jenisnya. --}}
<div x-data="{ type: @js($type) }" class="space-y-3">
    <div class="grid gap-3 sm:grid-cols-2">
        <x-ui.select name="type" :label="__('frm::frm.ui.field_type')" :required="true" x-model="type">
            @foreach (FieldType::cases() as $case)<option value="{{ $case->value }}" @selected($type === $case->value)>{{ $case->label() }}</option>@endforeach
        </x-ui.select>
        <x-ui.input name="label" :label="__('frm::frm.ui.field_label')" :value="old('label', $field?->label)" :required="true" />
    </div>
    <x-ui.input name="help" :label="__('frm::frm.ui.field_help')" :value="old('help', $field?->help)" />
    <x-ui.checkbox name="required" :label="__('frm::frm.ui.field_required')" :checked="(bool) old('required', $field?->required)" />
    <div x-show="type === 'text'">
        <x-ui.input name="max_length" type="number" min="1" max="2000" :label="__('frm::frm.ui.max_length')" :value="old('max_length', $field?->max_length)" />
    </div>
    <div x-show="type === 'number'" class="grid grid-cols-2 gap-3">
        <x-ui.input name="min" inputmode="decimal" :label="__('frm::frm.ui.min_value')" :value="old('min', $field?->min_value)" />
        <x-ui.input name="max" inputmode="decimal" :label="__('frm::frm.ui.max_value')" :value="old('max', $field?->max_value)" />
    </div>
    <div x-show="type === 'choice' || type === 'checklist'">
        <x-ui.field :label="__('frm::frm.ui.options')" id="options" :hint="__('frm::frm.ui.options_hint')" :error="$errors->first('options') ?: null">
            <textarea id="options" name="options" rows="4" aria-describedby="options-hint" class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base shadow-soft hover:border-royal sm:text-sm">{{ old('options', implode("\n", array_column($field?->options ?? [], 'label'))) }}</textarea>
        </x-ui.field>
    </div>
    <div x-show="type === 'photo'" class="grid grid-cols-2 gap-3">
        <x-ui.input name="min_photos" type="number" min="0" :label="__('frm::frm.ui.min_photos')" :value="old('min_photos', $field?->min_photos)" />
        <x-ui.input name="max_photos" type="number" min="1" :label="__('frm::frm.ui.max_photos')" :value="old('max_photos', $field?->max_photos)" />
    </div>
</div>
