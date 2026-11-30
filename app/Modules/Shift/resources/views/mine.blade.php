@php use App\Support\Locale\DateText; @endphp
{{-- SHF-004 portal Employee: hanya jadwal terbit milik sendiri. --}}
<x-layouts.employee :title="__('shf::shf.ui.mine_title')">
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('shf::shf.ui.mine_unlinked_title')" :description="__('shf::shf.ui.mine_unlinked_body')" /></x-ui.card>
    @else
        <div class="mb-3 flex items-center justify-between gap-2">
            <x-ui.button :href="route('shf.mine', ['from' => $previous])" variant="secondary" size="sm" icon="chevron-left">{{ __('shf::shf.ui.previous_period') }}</x-ui.button>
            <x-ui.button :href="route('shf.mine', ['from' => $next])" variant="secondary" size="sm">{{ __('shf::shf.ui.next_period') }}</x-ui.button>
        </div>
        @if ($entries->isEmpty())<x-ui.alert variant="info" class="mb-3">{{ __('shf::shf.ui.mine_empty') }}</x-ui.alert>@endif
        <ul class="space-y-2">
            @foreach ($dates as $d)
                @php $entry = $entries->get($d->toDateString()); $isToday = $d->toDateString() === ($entry ? now($entry->timezone)->toDateString() : $today); @endphp
                <li @class(['rounded-card bg-white p-4 shadow-soft', 'ring-2 ring-royal' => $isToday])>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-display font-bold tabular-nums">{{ DateText::weekday($d) }}</p>
                        <span class="flex items-center gap-2 text-xs font-semibold">
                            @if (($leaveDays ?? collect())->has($employee->id.':'.$d->toDateString()))<span class="inline-flex items-center gap-1 rounded-pill bg-pending-bg px-2.5 py-1 text-pending"><x-ui.icon name="sun" class="size-3.5" />{{ __('lev::lev.ui.on_leave') }}</span>@endif
                            @if ($isToday)<span class="rounded-pill bg-light px-2.5 py-1 text-royal">{{ __('shf::shf.ui.today') }}</span>@endif
                            @if ($entry && $entry->revision > 1)<span class="rounded-pill bg-pending-bg px-2.5 py-1 text-pending">{{ __('shf::shf.ui.updated') }}</span>@endif
                        </span>
                    </div>
                    @if ($entry)
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-sm">@include('shf::summary', ['entry' => $entry])@if ($entry->kind === 'shift')<span class="text-muted">{{ \App\Modules\Site\Models\Site::TIMEZONES[$entry->timezone] ?? $entry->timezone }}</span>@endif</div>
                        <p class="mt-1 text-sm text-muted break-words">{{ $entry->site->name }}@if ($entry->kind === 'shift' && $entry->break_minutes > 0) · {{ __('shf::shf.ui.break_value', ['minutes' => $entry->break_minutes]) }}@endif</p>
                    @else
                        <p class="mt-1 text-sm text-muted">{{ __('shf::shf.ui.unscheduled') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.employee>
