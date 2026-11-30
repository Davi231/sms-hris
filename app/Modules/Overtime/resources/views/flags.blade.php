@php $flags = [...$overtime->flags, ...($overtime->differsFromPlan() ? ['differs_from_plan'] : [])]; @endphp
@if ($flags !== [])
    <p class="mt-2 flex flex-wrap gap-2 text-xs font-semibold">
        @foreach ($flags as $flag)<span class="inline-flex items-center gap-1 rounded-pill bg-accent-soft/40 px-3 py-1 text-navy"><x-ui.icon name="exclamation-triangle" class="size-4" />{{ __('ovt::ovt.flag.'.$flag) }}</span>@endforeach
    </p>
@endif
