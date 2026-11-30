@php use App\Modules\Offboarding\Models\OffboardingCase; @endphp
<x-ui.select name="type" :label="__('off::off.ui.type')" :required="true">@foreach (OffboardingCase::TYPES as $t)<option value="{{ $t }}" @selected(old('type', $case?->type) === $t)>{{ __('off::off.type.'.$t) }}</option>@endforeach</x-ui.select>
<x-ui.input name="effective_date" type="date" :label="__('off::off.ui.effective_date')" :value="old('effective_date', $case?->effective_date?->toDateString())" :required="true" />
<x-ui.input name="reason" :label="__('off::off.ui.reason')" :value="old('reason', $case?->reason)" :required="true" maxlength="1000" />
