@php
    use Illuminate\Support\Str;
    $dash = '–';
    $label = $assignment->employee->employee_number.' · '.$assignment->employee->full_name;
@endphp
<x-layouts.management :title="$assignment->employee->full_name" :description="$assignment->employee->employee_number" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('asn::asn.ui.title'), 'href' => route('asn.index')], ['label' => $assignment->employee->full_name]]">
    <x-nav.clients />
    @include('asn::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">@include('asn::status', ['status' => $status])</div>
                    <p class="mt-1 text-sm text-muted break-words">{{ $assignment->project->name }} · {{ $assignment->site->name }}</p>
                </div>
                @if ($canManage && $editable)
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button :href="route('asn.mutate.form', $assignment)" icon="arrows-right-left">{{ __('asn::asn.ui.mutate') }}</x-ui.button>
                        @if ($status === 'planned')
                            <x-ui.modal-confirm id="asn-cancel" :name="$label" :title="__('asn::asn.ui.cancel_title')" :impact="__($assignment->previous_assignment_id ? 'asn::asn.ui.cancel_mutation_impact' : 'asn::asn.ui.cancel_impact')"
                                                :confirm-label="__('asn::asn.ui.cancel')" :action="route('asn.cancel', $assignment)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('asn::asn.ui.cancel') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @endif
            </div>
        </x-ui.card>

        <div class="grid gap-4 xl:grid-cols-2">
            <x-ui.card :title="__('asn::asn.ui.detail')" class="xl:self-start">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">{{ __('asn::asn.ui.client') }}</dt><dd class="break-words">{{ $assignment->project->client?->name ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.project') }}</dt><dd class="break-words">{{ $assignment->project->name }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.site') }}</dt><dd class="break-words">{{ $assignment->site->name }} ({{ $assignment->site->timezoneLabel() }})</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.position') }}</dt><dd class="break-words">{{ $position ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.start_date') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($assignment->start_date) }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.end_date') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::date($assignment->end_date) }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.supervisor') }}</dt><dd class="break-words">{{ $assignment->supervisor?->name ?? $dash }}</dd></div>
                    <div><dt class="text-muted">{{ __('asn::asn.ui.location_mode') }}</dt><dd>{{ __('asn::asn.location_mode.'.$assignment->location_mode) }}</dd></div>
                    @if ($assignment->reason)<div class="sm:col-span-2"><dt class="text-muted">{{ __('asn::asn.ui.reason') }}</dt><dd class="break-words">{{ $assignment->reason }}</dd></div>@endif
                    @if ($assignment->cancel_reason)<div class="sm:col-span-2"><dt class="text-muted">{{ __('asn::asn.ui.cancel_reason') }}</dt><dd class="break-words">{{ $assignment->cancel_reason }}</dd></div>@endif
                </dl>
            </x-ui.card>

            <div class="space-y-4 xl:self-start">
                @if ($linked->isNotEmpty() || $linkedHidden > 0)
                    <x-ui.card :title="__('asn::asn.ui.linked')">
                        @foreach ($linked as $other)
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                                <span class="break-words">{{ __($other->id === $assignment->previous_assignment_id ? 'asn::asn.ui.previous_one' : 'asn::asn.ui.next_one') }}: {{ $other->project->name }} · {{ $other->site->name }}
                                    <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::date($other->start_date) }} – {{ \App\Support\Locale\DateText::date($other->end_date) }}</span></span>
                                <x-ui.button :href="route('asn.show', $other)" variant="secondary" size="sm" icon="arrow-right">{{ __('asn::asn.ui.open') }}</x-ui.button>
                            </div>
                        @endforeach
                        @if ($linkedHidden > 0)<x-ui.alert variant="info" class="mt-2">{{ __('asn::asn.ui.linked_hidden') }}</x-ui.alert>@endif
                    </x-ui.card>
                @endif

                @if ($canManage && $editable)
                    <x-ui.card :title="__('asn::asn.ui.change_end')">
                        <form method="POST" action="{{ route('asn.end', $assignment) }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($assignment->fresh()) }}">
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.input name="end_date" type="date" :label="__('asn::asn.ui.end_date')" :value="old('end_date', $assignment->end_date->toDateString())" :min="$earliestEnd" :required="true" :hint="__('asn::asn.ui.end_hint')" />
                            <x-ui.input name="reason" :label="__('asn::asn.ui.reason')" :value="old('reason')" :required="true" />
                            @if ($canOverfill)<x-ui.input name="overfill_reason" :label="__('asn::asn.ui.overfill_reason')" :value="old('overfill_reason')" :hint="__('asn::asn.ui.overfill_hint')" />@endif
                            <x-ui.button type="submit" icon="check">{{ __('asn::asn.ui.save_end') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            </div>
        </div>

        <x-ui.card :title="__('asn::asn.ui.history')">
            @foreach ($assignment->changes as $c)
                <div class="border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                    <p><strong>{{ __('asn::asn.kind.'.$c->kind) }}</strong> <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($c->created_at, $assignment->site->timezone) }} · {{ $actors[$c->actor_id] ?? $dash }}</span></p>
                    @if (isset($c->summary['end_date']['before']))
                        <p class="mt-1 tabular-nums">{{ __('asn::asn.ui.end_date') }}: {{ \App\Support\Locale\DateText::value($c->summary['end_date']['before']) }} → <strong>{{ \App\Support\Locale\DateText::value($c->summary['end_date']['after']) }}</strong></p>
                    @elseif (isset($c->summary['start_date']))
                        <p class="mt-1 tabular-nums">{{ \App\Support\Locale\DateText::value($c->summary['start_date']) }} – {{ \App\Support\Locale\DateText::value($c->summary['end_date']) }}</p>
                    @endif
                    @if (isset($c->summary['overfill_reason']))<p class="mt-1 break-words">{{ __('asn::asn.ui.overfill_reason') }}: {{ $c->summary['overfill_reason'] }}</p>@endif
                    @if ($c->reason)<p class="mt-1 text-muted break-words">{{ $c->reason }}</p>@endif
                </div>
            @endforeach
        </x-ui.card>
    </div>
</x-layouts.management>
