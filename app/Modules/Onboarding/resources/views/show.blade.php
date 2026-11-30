@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$case->employee->full_name" :description="$case->employee->employee_number.' · '.__('onb::onb.ui.start_on', ['date' => DateText::date($case->start_date)])" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('onb::onb.ui.title'), 'href' => route('onb.index')]]">
    @include('onb::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('onb::onb.ui.checklist')">
                <div class="mb-2">@include('onb::status', ['status' => $case->getAttribute('status')])</div>
                @foreach ($case->items as $i)
                    <div class="border-b border-line py-3 text-sm last:border-0" data-item="{{ $i->kind }}">
                        <p class="font-semibold break-words">{{ $i->label }} @unless ($i->required)<span class="font-normal text-muted">({{ __('onb::onb.ui.optional') }})</span>@endunless — {{ $i->status === 'waived' ? __('onb::onb.ui.waived') : ($satisfied[$i->id] ? __('onb::onb.ui.complete') : __('onb::onb.ui.pending')) }}</p>
                        <p class="text-muted break-words">{{ __('onb::onb.kind.'.$i->kind) }}@if ($i->due_date) · {{ __('onb::onb.ui.due', ['date' => DateText::date($i->due_date)]) }}@endif @if ($i->note) · {{ $i->note }}@endif</p>
                        @if ($canUpdate || $canWaive)
                            <form method="POST" action="{{ route('onb.item', $i) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                                <x-ui.input name="note" id="note-{{ $i->id }}" :label="__('onb::onb.ui.note')" /><x-ui.input name="due_date" id="due-{{ $i->id }}" type="date" :label="__('onb::onb.ui.due_label')" :value="$i->due_date?->toDateString()" />
                                @if ($canUpdate && $i->kind === 'manual')<x-ui.button type="submit" name="status" value="done" variant="secondary" icon="check">{{ __('onb::onb.ui.mark_done') }}</x-ui.button>@endif
                                @if ($canUpdate)<x-ui.button type="submit" name="status" value="pending" variant="secondary">{{ __('onb::onb.ui.mark_pending') }}</x-ui.button>@endif
                                @if ($canWaive)<x-ui.button type="submit" name="status" value="waived" variant="secondary">{{ __('onb::onb.ui.waive') }}</x-ui.button>@endif
                            </form>
                        @endif
                    </div>
                @endforeach
            </x-ui.card>
            <x-ui.card :title="__('onb::onb.ui.handover')">
                @forelse ($placements as $p)<p class="text-sm break-words tabular-nums">{{ $p->project->name }} · {{ $p->site->name }} · {{ DateText::date($p->start_date) }} – {{ DateText::date($p->end_date) }}</p>
                @empty<p class="text-sm text-muted">{{ __('onb::onb.ui.no_placement') }}</p>@endforelse
            </x-ui.card>
        </div>
        <div class="space-y-4 xl:self-start">
            <x-ui.card><p class="text-sm">{{ __('onb::onb.ui.pic') }}: <strong>{{ $case->pic?->name ?? '–' }}</strong></p>@if ($case->reason)<p class="text-sm break-words">{{ $case->reason }}</p>@endif</x-ui.card>
            @foreach ($steps as $step)
                <form method="POST" action="{{ route('onb.step', [$case, $step]) }}" class="space-y-2 rounded-card bg-white p-4 shadow-soft">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if ($step === 'pic')<x-ui.input name="pic" :label="__('onb::onb.ui.pic_input')" :required="true" />@endif
                    @if ($step === 'cancel')<x-ui.input name="reason" :label="__('onb::onb.ui.note')" :required="true" />@endif
                    <x-ui.button type="submit" :variant="in_array($step, ['verify', 'activate']) ? 'primary' : 'secondary'">{{ __('onb::onb.step.'.$step) }}</x-ui.button></form>
            @endforeach
        </div>
    </div>
</x-layouts.management>
