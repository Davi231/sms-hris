@php use App\Modules\Kpi\Models\KpiIndicator;
    $reference = old('form_field', $indicator?->form_template_id ? ($indicator->field_key ? $indicator->form_template_id.':'.$indicator->field_key : (string) $indicator->form_template_id) : ''); @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-ui.input name="name" :label="__('kpi::kpi.ui.indicator')" :value="old('name', $indicator?->name)" :required="true" maxlength="150" />
    <x-ui.input name="unit" :label="__('kpi::kpi.ui.unit')" :value="old('unit', $indicator?->unit)" maxlength="30" />
    <x-ui.input name="weight" :label="__('kpi::kpi.ui.weight')" :value="old('weight', $indicator ? (string) $indicator->weight : '')" inputmode="decimal" :required="true" />
    <x-ui.select name="direction" :label="__('kpi::kpi.ui.direction')" :required="true">@foreach (KpiIndicator::DIRECTIONS as $d)<option value="{{ $d }}" @selected(old('direction', $indicator?->direction ?? 'higher') === $d)>{{ __('kpi::kpi.direction.'.$d) }}</option>@endforeach</x-ui.select>
    <x-ui.select name="source" :label="__('kpi::kpi.ui.source')" :required="true">@foreach (KpiIndicator::SOURCES as $s)<option value="{{ $s }}" @selected(old('source', $indicator?->source ?? 'manual') === $s)>{{ __('kpi::kpi.source.'.$s) }}</option>@endforeach</x-ui.select>
    <x-ui.select name="form_field" :label="__('kpi::kpi.ui.form_field')" :hint="__('kpi::kpi.ui.form_field_hint')" :placeholder="__('kpi::kpi.ui.choose')">
        <optgroup label="{{ __('kpi::kpi.ui.forms_group') }}">@foreach ($choices['templates'] as $value => $label)<option value="{{ $value }}" @selected($reference === (string) $value)>{{ $label }}</option>@endforeach</optgroup>
        <optgroup label="{{ __('kpi::kpi.ui.fields_group') }}">@foreach ($choices['fields'] as $value => $label)<option value="{{ $value }}" @selected($reference === (string) $value)>{{ $label }}</option>@endforeach</optgroup>
    </x-ui.select>
</div>
