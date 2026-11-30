@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('lev::lev.ui.calendar')" :description="__('lev::lev.ui.calendar_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.calendar')]]">
    <x-nav.time /><x-nav.leave />
    <form method="GET" action="{{ route('lev.calendar') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-52"><x-ui.input name="month" type="month" :label="__('lev::lev.ui.month')" :value="$month" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('lev.calendar', ['month' => $previous])" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
        <x-ui.button :href="route('lev.calendar', ['month' => $next])" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
    </form>
    <div class="space-y-3">
        @forelse ($days as $date => $requests)
            <x-ui.card :title="DateText::weekday($date)">
                @foreach ($requests as $r)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                        <a class="inline-flex min-h-11 items-center break-words font-semibold text-royal underline" href="{{ route('lev.show', $r) }}">{{ $r->employee->full_name }}</a>
                        <span class="flex flex-wrap items-center gap-2"><span class="text-muted">{{ $r->type->name }}</span>@include('lev::status', ['status' => $r->getAttribute('status')])</span>
                    </div>
                @endforeach
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="calendar" :title="__('lev::lev.ui.calendar_empty')" :description="__('lev::lev.ui.calendar_description')" /></x-ui.card>
        @endforelse
    </div>
</x-layouts.management>
