@php use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('att::att.ui.request_correction')">
    @include('att::partials_feedback')
    <x-ui.card>
        <form method="POST" action="{{ route('att.mine.correction.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="work_date" type="date" :label="__('att::att.ui.work_date')" :value="old('work_date', $date)" :required="true" />
            <x-ui.input name="clock_in" type="time" :label="__('att::att.type.in')" :value="old('clock_in')" :hint="__('att::att.ui.time_hint')" />
            <x-ui.input name="clock_out" type="time" :label="__('att::att.type.out')" :value="old('clock_out')" />
            <x-ui.input name="reason" :label="__('common.ui.reason')" :value="old('reason')" :required="true" />
            <x-ui.input name="evidence" type="file" accept="image/*,.pdf" :label="__('att::att.ui.attach_evidence')" :required="$evidenceRequired" />
            <x-ui.button type="submit" icon="paper-airplane" class="w-full justify-center">{{ __('att::att.ui.send') }}</x-ui.button>
            <x-ui.button :href="route('att.mine')" variant="secondary" icon="arrow-left" class="w-full justify-center">{{ __('att::att.ui.back') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.employee>
