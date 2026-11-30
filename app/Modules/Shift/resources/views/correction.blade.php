@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="$correction->number()" :description="$correction->project->name.' · '.$correction->site->name"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.publish_title'), 'href' => route('shf.publish')], ['label' => $correction->number()]]">
    <x-nav.time />
    @include('shf::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-center gap-2">@include('shf::state', ['state' => $correction->getAttribute('status')])<span class="text-sm text-muted">{{ DateText::date($correction->from_date) }} – {{ DateText::date($correction->to_date) }} · {{ $correction->site->timezoneLabel() }}</span></div>
            <p class="mt-2 text-sm break-words"><span class="text-muted">{{ __('common.ui.reason') }}:</span> {{ $correction->reason }}</p>
            <p class="mt-2 text-sm text-muted">{{ __('shf::shf.ui.correction_note') }}</p>
        </x-ui.card>
        <x-ui.card :title="__('shf::shf.ui.changes')">
            @foreach ($entries as $row)
                <div class="grid gap-1 border-b border-line py-2 text-sm last:border-0 sm:grid-cols-3">
                    <div><span class="block font-semibold break-words">{{ $row->employee->full_name }}</span><span class="text-xs text-muted tabular-nums">{{ DateText::weekday($row->work_date) }}</span></div>
                    <div><span class="block text-xs text-muted">{{ __('shf::shf.ui.before') }}</span>@if ($before[$row->id])@include('shf::summary', ['entry' => $before[$row->id]])@else<span class="text-muted">{{ __('shf::shf.ui.unscheduled') }}</span>@endif</div>
                    <div><span class="block text-xs text-muted">{{ __('shf::shf.ui.after') }}</span>@include('shf::summary', ['entry' => $row]) @include('shf::state', ['state' => $row->state])</div>
                </div>
            @endforeach
        </x-ui.card>
    </div>
</x-layouts.management>
