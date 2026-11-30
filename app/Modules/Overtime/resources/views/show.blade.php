@php use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$overtime->number()" :description="$overtime->employee->full_name"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('ovt::ovt.ui.title'), 'href' => route('ovt.index')], ['label' => $overtime->number()]]">
    <x-nav.time /><x-nav.overtime />
    @include('ovt::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('ovt::ovt.ui.plan')">
                <div class="flex flex-wrap items-center gap-2">@include('ovt::status', ['status' => $overtime->getAttribute('status')])<span class="text-sm text-muted break-words">{{ $overtime->employee->employee_number }} · {{ $overtime->site?->name ?? __('ovt::ovt.ui.no_site') }}</span></div>
                <p class="mt-2 text-sm">@include('ovt::plan')</p>
                <p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('common.ui.reason') }}:</span> {{ $overtime->reason }}</p>
                @include('ovt::flags')
                @if ($overtime->decision_note)<p class="mt-2 text-sm break-words"><span class="text-muted">{{ __('ovt::ovt.ui.decision_note') }}:</span> {{ $overtime->decision_note }}</p>@endif
                @if ($overtime->cancel_reason)<p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('ovt::ovt.ui.cancel_reason') }}:</span> {{ $overtime->cancel_reason }}</p>@endif
                @if ($approval)<x-ui.button :href="route('approvals.show', $approval)" variant="secondary" size="sm" icon="clipboard-document-check" class="mt-3">{{ __('ovt::ovt.ui.approval') }}</x-ui.button>@endif
            </x-ui.card>
            <x-ui.card :title="__('ovt::ovt.ui.actual')">
                @if ($overtime->counted_minutes === null)
                    <p class="text-sm text-muted">{{ __('ovt::ovt.ui.actual_none') }}</p>
                @else
                    <p class="text-sm tabular-nums">{{ DateText::dateTime($overtime->actual_start, $overtime->timezone) }} – {{ DateText::dateTime($overtime->actual_end, $overtime->timezone) }}</p>
                    <p class="mt-1 text-sm">{{ __('ovt::ovt.ui.counted_line', ['counted' => $overtime->counted_minutes, 'excess' => $overtime->excess_minutes]) }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('ovt::ovt.source.'.$overtime->actual_source) }}</p>
                    @if ($overtime->realization_note)<p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('ovt::ovt.ui.note') }}:</span> {{ $overtime->realization_note }}</p>@endif
                    @if ($evidence)<x-ui.button :href="$evidence" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="paper-clip" class="mt-3">{{ __('ovt::ovt.ui.view_evidence') }}</x-ui.button>@endif
                @endif
                @if ($overtime->verified_at)
                    <p class="mt-3 border-t border-line pt-3 text-sm font-semibold">{{ __('ovt::ovt.ui.verified_line', ['count' => $overtime->verified_minutes]) }} · <span class="font-normal text-muted">{{ DateText::dateTime($overtime->verified_at, $overtime->timezone) }}</span></p>
                    @if ($overtime->verification_note)<p class="mt-1 text-sm break-words"><span class="text-muted">{{ __('ovt::ovt.ui.verification_note') }}:</span> {{ $overtime->verification_note }}</p>@endif
                @endif
                @if ($overtime->export_id)<p class="mt-1 text-sm text-muted">{{ __('ovt::ovt.ui.in_batch', ['id' => $overtime->export_id]) }}</p>@endif
            </x-ui.card>
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canVerify)
                <x-ui.card :title="__('ovt::ovt.ui.verify_title')">
                    @if ($typedByMe)
                        <p class="text-sm">{{ __('ovt::ovt.ui.verify_by_other') }}</p>
                    @else
                    <form method="POST" action="{{ route('ovt.verify', $overtime) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="decision" value="verify"><input type="hidden" name="version" value="{{ RecordVersion::of($overtime->withoutRelations()) }}">
                        <x-ui.input name="extra_minutes" type="number" min="0" :max="$overtime->excess_minutes" :label="__('ovt::ovt.ui.extra_minutes')" :value="old('extra_minutes', 0)" :hint="__('ovt::ovt.ui.extra_hint', ['counted' => $overtime->counted_minutes, 'excess' => $overtime->excess_minutes])" />
                        <x-ui.input name="note" :label="__('ovt::ovt.ui.verification_note')" :value="old('note')" :hint="__('ovt::ovt.ui.note_hint')" />
                        <x-ui.button type="submit" icon="check-badge">{{ __('ovt::ovt.ui.verify') }}</x-ui.button>
                    </form>
                    @endif
                    <x-ui.modal-confirm id="overtime-decline" class="mt-3" :name="$overtime->number().' · '.$overtime->employee->full_name" :title="__('ovt::ovt.ui.decline_title')" :impact="__('ovt::ovt.ui.decline_impact')" :confirm-label="__('ovt::ovt.ui.decline')"
                        :action="route('ovt.verify', $overtime)" variant="danger" :fields="['key' => (string) Str::uuid(), 'decision' => 'decline', 'version' => RecordVersion::of($overtime->withoutRelations())]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('ovt::ovt.ui.decline') }}</x-ui.button></x-slot:trigger>
                    </x-ui.modal-confirm>
                </x-ui.card>
            @endif
            @if ($canRealize)
                <x-ui.card :title="__('ovt::ovt.ui.record_actual')">
                    <form method="POST" action="{{ route('ovt.realize', $overtime) }}" enctype="multipart/form-data" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        @include('ovt::realize_fields')
                        <x-ui.button type="submit" variant="secondary" icon="clock">{{ __('ovt::ovt.ui.save_actual') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            @if ($canReverse)
                <x-ui.card>
                    <x-ui.modal-confirm id="overtime-cancel" :name="$overtime->number().' · '.$overtime->employee->full_name" :title="__('ovt::ovt.ui.reverse_title')" :impact="__('ovt::ovt.ui.reverse_impact')"
                        :confirm-label="__('ovt::ovt.ui.reverse')" :action="route('ovt.cancel', $overtime)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('ovt::ovt.ui.reverse') }}</x-ui.button></x-slot:trigger>
                    </x-ui.modal-confirm>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
