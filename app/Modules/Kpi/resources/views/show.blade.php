@php use App\Modules\Kpi\KpiText; use App\Support\Locale\DateText; use Illuminate\Support\Str; $status = $assessment->getAttribute('status'); @endphp
<x-layouts.management :title="$assessment->number()" :description="$assessment->employee->full_name.' · '.KpiText::period($assessment->period_start)"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.title'), 'href' => route('kpi.index')], ['label' => $assessment->number()]]">
    <x-nav.work />
    @include('kpi::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card>
                <div class="flex flex-wrap items-center gap-2">@include('kpi::status', ['status' => $status])
                    <span class="text-sm text-muted break-words tabular-nums">{{ $assessment->employee->employee_number }}@if ($assessment->site) · {{ $assessment->site->name }} · {{ $assessment->project?->name }}@endif · {{ $assessment->templateVersion->name }} ({{ __('kpi::kpi.ui.version', ['number' => $assessment->templateVersion->version]) }})</span></div>
                @if ($assessment->decision_note && ! $own)<p class="mt-2 text-sm break-words">{{ $assessment->decision_note }}</p>@endif
                @if ($assessment->cancel_reason)<p class="mt-2 text-sm break-words">{{ $assessment->cancel_reason }}</p>@endif
                @if ($own)<p class="mt-2 text-sm font-semibold">{{ __('kpi::kpi.ui.own_hidden') }}</p>@endif
            </x-ui.card>

            @unless ($own)
                <x-ui.card :title="$shown ? __('kpi::kpi.ui.result', ['number' => $shown->revision]) : __('kpi::kpi.ui.total')">
                    @if ($shown === null)
                        <p class="text-sm text-muted">{{ __('kpi::kpi.ui.no_result') }}</p>
                    @else
                        @if ($shown->revision !== $latest->revision)<x-ui.alert variant="info" class="mb-3">{{ __('kpi::kpi.ui.old_revision') }}</x-ui.alert>
                        @elseif ($status === 'assigned' && $shown->status === 'draft')<x-ui.alert variant="info" class="mb-3">{{ __('kpi::kpi.ui.needs_recalc') }}</x-ui.alert>
                        @elseif ($changed)<x-ui.alert variant="error" class="mb-3">{{ __('kpi::kpi.ui.changed_since') }}</x-ui.alert>@endif
                        <p class="font-display text-2xl font-bold tabular-nums" data-total>{{ KpiText::score($shown->total) }}</p>
                        <p class="text-sm text-muted tabular-nums">{{ __('kpi::kpi.ui.total') }} · {{ DateText::dateTime($shown->calculated_at) }} · {{ __('kpi::kpi.ui.formula', ['version' => $shown->formula]) }}@if (($shown->parameters['score_cap'] ?? 0) > 0) · {{ __('kpi::kpi.ui.cap', ['cap' => KpiText::value((float) $shown->parameters['score_cap'])]) }}@endif</p>
                        <ul class="mt-2">@foreach ($shown->lines as $line)@include('kpi::line', ['line' => $line])@endforeach</ul>
                    @endif
                </x-ui.card>

                <x-ui.card :title="__('kpi::kpi.ui.manage_targets')">
                    <ul>
                        @foreach ($assessment->templateVersion->indicators as $i)
                            @php $target = $targets[$i->id] ?? null; $manual = $inputs->get($i->id.':actual'); $override = $inputs->get($i->id.':override'); @endphp
                            <li class="border-b border-line py-3 text-sm last:border-0">
                                <p class="font-semibold break-words">{{ $i->name }} <span class="font-normal text-muted tabular-nums">· {{ KpiText::value($i->weight) }}% · {{ __('kpi::kpi.source.'.$i->source) }}</span></p>
                                <p class="mt-0.5 tabular-nums">{{ $target ? __('kpi::kpi.ui.current_target', ['value' => KpiText::value($target->value), 'date' => DateText::date($target->effective_from)]) : __('kpi::kpi.reasons.no_target') }}</p>
                                @if ($manual?->value !== null)<p class="text-muted break-words tabular-nums">{{ __('kpi::kpi.ui.current_manual', ['value' => KpiText::value($manual->value)]) }} · {{ $manual->note }}</p>@endif
                                @if ($override?->value !== null)<p class="text-muted break-words tabular-nums">{{ __('kpi::kpi.ui.current_override', ['value' => KpiText::value($override->value)]) }} · {{ $override->note }}</p>@endif
                                <div class="mt-2 flex flex-col gap-1">
                                    @if ($canCalculate)
                                        @foreach ($i->source === 'manual' ? ['actual' => 'manual_value', 'override' => 'override_score'] : ['override' => 'override_score'] as $kind => $labelKey)
                                            <details><summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('kpi::kpi.ui.'.$labelKey) }}</summary>
                                                <form method="POST" action="{{ route('kpi.input', [$assessment, $i]) }}" class="grid gap-3 py-2 sm:grid-cols-3">@csrf
                                                    <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}"><input type="hidden" name="kind" value="{{ $kind }}">
                                                    <x-ui.input name="value" id="{{ $kind }}-{{ $i->id }}" :label="__('kpi::kpi.ui.'.$labelKey)" inputmode="decimal" :hint="__('kpi::kpi.ui.blank_clears')" />
                                                    <div class="sm:col-span-2"><x-ui.input name="note" id="{{ $kind }}-note-{{ $i->id }}" :label="__('kpi::kpi.ui.reason')" :required="true" maxlength="500" /></div>
                                                    <div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('kpi::kpi.ui.save') }}</x-ui.button></div>
                                                </form>
                                            </details>
                                        @endforeach
                                    @endif
                                    @if ($canAssign)
                                        <details><summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('kpi::kpi.ui.change_target') }}</summary>
                                            <form method="POST" action="{{ route('kpi.target', [$assessment, $i]) }}" class="grid gap-3 py-2 sm:grid-cols-3">@csrf
                                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                                                <x-ui.input name="value" id="target-{{ $i->id }}" :label="__('kpi::kpi.ui.new_target')" inputmode="decimal" :required="true" />
                                                <x-ui.input name="effective_from" id="effective-{{ $i->id }}" type="date" :label="__('kpi::kpi.ui.effective_from')" :required="true" :value="$target?->effective_from->toDateString()" />
                                                <x-ui.input name="reason" id="reason-{{ $i->id }}" :label="__('kpi::kpi.ui.reason')" :required="true" maxlength="500" />
                                                <div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('kpi::kpi.ui.save') }}</x-ui.button></div>
                                            </form>
                                        </details>
                                    @endif
                                    @php $history = $assessment->targets->where('indicator_id', $i->id); @endphp
                                    @if ($history->count() > 1)
                                        <details><summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-royal">{{ __('kpi::kpi.ui.target_history') }}</summary>
                                            <ul class="py-1 text-muted tabular-nums">@foreach ($history->sortByDesc('version') as $h)<li class="break-words">{{ KpiText::value($h->value) }} · {{ DateText::date($h->effective_from) }}@if ($h->reason) · {{ $h->reason }}@endif</li>@endforeach</ul>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endunless
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canCalculate || $canSubmit || $canReopen || $canCancel)
                <x-ui.card :title="__('kpi::kpi.ui.actions')">
                    <div class="flex flex-wrap gap-2">
                        @if ($canCalculate)
                            <form method="POST" action="{{ route('kpi.calculate', $assessment) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                                <x-ui.button type="submit" :variant="$canSubmit ? 'secondary' : 'primary'" icon="calculator">{{ __('kpi::kpi.ui.calculate') }}</x-ui.button></form>
                        @endif
                        @if ($canSubmit)
                            <form method="POST" action="{{ route('kpi.submit', $assessment) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                                <x-ui.button type="submit" icon="paper-airplane">{{ __('kpi::kpi.ui.submit') }}</x-ui.button></form>
                        @endif
                        @foreach (array_filter(['reopen' => $canReopen, 'cancel' => $canCancel]) as $action => $enabled)
                            <x-ui.modal-confirm id="{{ $action }}-kpi" :name="$assessment->number().' · '.$assessment->employee->full_name" :title="__('kpi::kpi.ui.'.$action.'_title')" :impact="__('kpi::kpi.ui.'.$action.'_impact')" :confirm-label="__('kpi::kpi.ui.'.$action)"
                                :action="route('kpi.'.$action, $assessment)" :variant="$action === 'cancel' ? 'danger' : 'primary'" :fields="['key' => (string) Str::uuid(), 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" :icon="$action === 'cancel' ? 'x-circle' : 'arrow-path'">{{ __('kpi::kpi.ui.'.$action) }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif
            @if ($blockedReview)<x-ui.alert variant="info">{{ __('kpi::kpi.ui.author_cannot_review') }}</x-ui.alert>@endif
            @if ($canReview)
                <x-ui.card :title="__('kpi::kpi.ui.review')">
                    <form method="POST" action="{{ route('kpi.review', $assessment) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="decision" value="approve"><input type="hidden" name="version" value="{{ $version }}">
                        <x-ui.input name="note" :label="__('kpi::kpi.ui.review_note')" :value="old('note')" />
                        <x-ui.button type="submit" icon="check-badge" :disabled="$changed">{{ __('kpi::kpi.ui.approve') }}</x-ui.button>
                    </form>
                    <div class="mt-3">
                        <x-ui.modal-confirm id="return-kpi" :name="$assessment->number().' · '.$assessment->employee->full_name" :title="__('kpi::kpi.ui.return_title')" :impact="__('kpi::kpi.ui.return_impact')" :confirm-label="__('kpi::kpi.ui.return')"
                            :action="route('kpi.review', $assessment)" variant="danger" :fields="['key' => (string) Str::uuid(), 'decision' => 'return', 'version' => $version]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-uturn-left">{{ __('kpi::kpi.ui.return') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    </div>
                </x-ui.card>
            @endif
            @if (! $own && $assessment->results->isNotEmpty())
                <x-ui.card :title="__('kpi::kpi.ui.history')">
                    @foreach ($assessment->results->sortByDesc('revision') as $r)
                        <div class="border-b border-line py-3 text-sm last:border-0">
                            <div class="flex flex-wrap items-center justify-between gap-2"><a href="{{ route('kpi.show', ['assessment' => $assessment, 'revision' => $r->revision]) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('kpi::kpi.ui.revision', ['number' => $r->revision]) }}</a>@include('kpi::status', ['status' => $r->status])</div>
                            <p class="text-muted tabular-nums">{{ __('kpi::kpi.ui.total') }}: {{ KpiText::score($r->total) }}</p>
                            @if ($r->decided_at)<p class="text-muted break-words">{{ __('kpi::kpi.ui.decided', ['name' => $deciders->get($r->decided_by, '–'), 'date' => DateText::dateTime($r->decided_at)]) }}@if ($r->decision_note) · {{ $r->decision_note }}@endif</p>@endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
