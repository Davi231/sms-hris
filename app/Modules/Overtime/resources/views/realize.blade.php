@php use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('ovt::ovt.ui.record_actual')">
    @include('ovt::partials_feedback')
    <x-ui.card :title="$overtime->number()">
        <p class="mb-3 text-sm">@include('ovt::plan')</p>
        <form method="POST" action="{{ route('ovt.mine.realize', $overtime) }}" enctype="multipart/form-data" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            @include('ovt::realize_fields')
            <x-ui.button type="submit" icon="check" class="w-full justify-center">{{ __('ovt::ovt.ui.save_actual') }}</x-ui.button>
            <x-ui.button :href="route('ovt.mine')" variant="secondary" icon="arrow-left" class="w-full justify-center">{{ __('ovt::ovt.ui.back') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.employee>
