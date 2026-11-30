@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('att::att.ui.new_correction')" :description="__('att::att.ui.corrections_note')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.corrections'), 'href' => route('att.corrections')], ['label' => __('att::att.ui.new_correction')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <form method="GET" action="{{ route('att.corrections.create') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-60"><x-ui.input name="number" :label="__('att::att.ui.employee_number')" :value="$number" :required="true" /></div>
        <div class="w-44"><x-ui.input name="date" type="date" :label="__('att::att.ui.date')" :value="$date" :required="true" /></div>
        <x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('att::att.ui.find') }}</x-ui.button>
    </form>
    @if ($unknown)<x-ui.alert class="mb-4">{{ __('att::att.errors.import_unknown') }}</x-ui.alert>@endif
    @if ($employee)
        <x-ui.card :title="$employee->full_name">
            <p class="flex flex-wrap gap-2 text-sm">@if ($record || $shift?->kind === 'shift')@include('att::times', ['record' => $record, 'shift' => $shift])@else<span class="text-muted">{{ __('att::att.errors.no_shift') }}</span>@endif</p>
            <form method="POST" action="{{ route('att.corrections.store') }}" enctype="multipart/form-data" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}"><input type="hidden" name="work_date" value="{{ $date }}">
                <x-ui.input name="clock_in" type="time" :label="__('att::att.type.in')" :value="old('clock_in')" />
                <x-ui.input name="clock_out" type="time" :label="__('att::att.type.out')" :value="old('clock_out')" />
                <div class="sm:col-span-2"><x-ui.input name="reason" :label="__('common.ui.reason')" :value="old('reason')" :required="true" /></div>
                <div class="sm:col-span-2"><x-ui.input name="evidence" type="file" accept="image/*,.pdf" :label="__('att::att.ui.attach_evidence')" /></div>
                <div><x-ui.button type="submit" icon="paper-airplane">{{ __('att::att.ui.send') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif
</x-layouts.management>
