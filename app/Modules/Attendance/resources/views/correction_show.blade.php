@php use App\Support\Locale\DateText; $show = fn ($at) => $at ? DateText::dateTime($at, $correction->timezone) : __('att::att.ui.unchanged'); @endphp
<x-layouts.management :title="$correction->number()" :description="$correction->employee->full_name.' · '.DateText::date($correction->work_date)"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.corrections'), 'href' => route('att.corrections')], ['label' => $correction->number()]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-2">
        <x-ui.card :title="__('att::att.ui.requested')">
            <div class="flex flex-wrap items-center gap-2">@include('att::state', ['state' => $correction->getAttribute('status')])<span class="text-sm text-muted break-words">{{ $correction->project->name }} · {{ $correction->site->name }}</span></div>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">{{ __('att::att.type.in') }}</dt><dd class="font-semibold tabular-nums">{{ $show($correction->requested_in_at) }}</dd></div>
                <div><dt class="text-muted">{{ __('att::att.type.out') }}</dt><dd class="font-semibold tabular-nums">{{ $show($correction->requested_out_at) }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-muted">{{ __('common.ui.reason') }}</dt><dd class="break-words">{{ $correction->reason }}</dd></div>
            </dl>
            @if ($evidence)<x-ui.button :href="$evidence" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="paper-clip" class="mt-3">{{ __('att::att.ui.view_evidence') }}</x-ui.button>@endif
        </x-ui.card>
        <x-ui.card :title="__('att::att.ui.current_record')">
            @if ($record)
                <div class="flex flex-wrap items-center gap-2">@include('att::state', ['state' => $record->state])</div>
                <p class="mt-2 flex flex-wrap gap-2 text-sm">@include('att::times', ['record' => $record, 'shift' => null])</p>
            @else
                <p class="text-sm text-muted">{{ __('att::att.ui.no_record') }}</p>
            @endif
            <p class="mt-3 text-sm text-muted">{{ __('att::att.ui.decision_note') }}</p>
        </x-ui.card>
    </div>
</x-layouts.management>
