{{-- Ringkasan aturan satu field. --}}
@php
    $rules = array_values(array_filter([
        $field->required ? __('frm::frm.ui.rule_required') : __('frm::frm.ui.rule_optional'),
        $field->type->value === 'text' && $field->max_length ? __('frm::frm.ui.rule_length', ['max' => $field->max_length]) : null,
        $field->min_value !== null ? __('frm::frm.ui.rule_min', ['min' => $field->min_value]) : null,
        $field->max_value !== null ? __('frm::frm.ui.rule_max', ['max' => $field->max_value]) : null,
        $field->options ? implode(', ', array_column($field->options, 'label')) : null,
        $field->type->value === 'photo' ? __('frm::frm.ui.rule_photos', ['min' => $field->min_photos, 'max' => $field->max_photos]) : null,
    ]));
@endphp
<span class="text-sm text-muted break-words">{{ $field->type->label() }} · {{ implode(' · ', $rules) }}</span>
