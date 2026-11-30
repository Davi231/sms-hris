@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$leave->number()" :description="$leave->employee->full_name.' · '.$leave->type->name"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.title'), 'href' => route('lev.index')], ['label' => $leave->number()]]">
    <x-nav.time /><x-nav.leave />
    @include('lev::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('lev::lev.ui.summary')">
                <div class="flex flex-wrap items-center gap-2">@include('lev::status', ['status' => $leave->getAttribute('status')])<span class="text-sm text-muted break-words">{{ $leave->employee->employee_number }} · {{ $leave->site?->name ?? __('lev::lev.ui.no_site') }}</span></div>
                <p class="mt-2 text-sm tabular-nums">{{ DateText::date($leave->start_date) }} – {{ DateText::date($leave->end_date) }} · {{ __('lev::lev.ui.day_count', ['count' => $leave->days]) }}</p>
                <p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('common.ui.reason') }}:</span> {{ $leave->reason }}</p>
                @if ($leave->decision_note)<p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('lev::lev.ui.decision_note') }}:</span> {{ $leave->decision_note }}</p>@endif
                @if ($leave->cancel_reason)<p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('lev::lev.ui.cancel_reason') }}:</span> {{ $leave->cancel_reason }}</p>@endif
                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($attachment)<x-ui.button :href="$attachment" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="paper-clip">{{ __('lev::lev.ui.view_attachment') }}</x-ui.button>@endif
                    @if ($approval)<x-ui.button :href="route('approvals.show', $approval)" variant="secondary" size="sm" icon="clipboard-document-check">{{ __('lev::lev.ui.approval') }}</x-ui.button>@endif
                </div>
            </x-ui.card>
            <x-ui.card :title="__('lev::lev.ui.counted_dates')">
                <ul class="flex flex-wrap gap-2 text-sm">@foreach ($dates as $d)<li class="rounded-pill bg-light px-3 py-1 tabular-nums">{{ DateText::date($d->date) }}</li>@endforeach</ul>
            </x-ui.card>
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($summary)
                <x-ui.card :title="__('lev::lev.ui.balance')">
                    <p class="text-sm font-semibold">{{ __('lev::lev.ui.available', ['days' => $summary['available']]) }}</p>
                    <p class="text-sm text-muted">{{ __('lev::lev.ui.balance_line', $summary) }}</p>
                    <p class="text-xs text-muted tabular-nums">{{ DateText::date($leave->balance->period_start) }} – {{ DateText::date($leave->balance->period_end) }}</p>
                </x-ui.card>
            @endif
            @if ($canWithdraw || $canReverse)
                <x-ui.card>
                    <x-ui.modal-confirm id="leave-cancel" :name="$leave->number().' · '.$leave->employee->full_name" :title="__($canReverse ? 'lev::lev.ui.reverse_title' : 'lev::lev.ui.withdraw_title')" :impact="__($canReverse ? 'lev::lev.ui.reverse_impact' : 'lev::lev.ui.withdraw_impact')"
                        :confirm-label="__($canReverse ? 'lev::lev.ui.reverse' : 'lev::lev.ui.withdraw')" :action="route('lev.cancel', $leave)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __($canReverse ? 'lev::lev.ui.reverse' : 'lev::lev.ui.withdraw') }}</x-ui.button></x-slot:trigger>
                    </x-ui.modal-confirm>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
