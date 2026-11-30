@php
    use App\Modules\Assignment\Models\Assignment;
    use Illuminate\Support\Str;
    $mutation = $current !== null;
    $title = $mutation ? __('asn::asn.ui.mutate_title') : __('asn::asn.ui.add');
    $value = fn (string $field, $default = null) => old($field, $values[$field] ?? $default);
    $crumbs = [['label' => __('common.nav.management.clients_projects')], ['label' => __('asn::asn.ui.title'), 'href' => route('asn.index')]];
    if ($mutation) { $crumbs[] = ['label' => $current->employee->full_name, 'href' => route('asn.show', $current)]; }
    $crumbs[] = ['label' => $title];
@endphp
<x-layouts.management :title="$title" :description="__($mutation ? 'asn::asn.ui.mutate_description' : 'asn::asn.ui.add_description')" :breadcrumbs="$crumbs">
    <x-nav.clients />
    @include('asn::partials_feedback')

    <div class="max-w-3xl space-y-4">
        @unless ($mutation)
            <x-ui.card :title="__('asn::asn.ui.step_employee')">
                <form method="GET" action="{{ route('asn.create') }}" class="flex flex-wrap items-end gap-3">
                    <div class="min-w-56 flex-1"><x-ui.input name="number" :label="__('asn::asn.ui.employee_number')" :value="$values['employee_number'] ?? ''" :required="true" :hint="__('asn::asn.ui.lookup_hint')" :error="$lookupError" /></div>
                    <x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('asn::asn.ui.lookup') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endunless

        @if ($employee)
            <x-ui.card>
                <p class="text-sm text-muted">{{ __('asn::asn.ui.employee') }}</p>
                <p class="font-display text-lg font-bold break-words">{{ $employee->full_name }}</p>
                <p class="text-sm text-muted"><code class="text-xs">{{ $employee->employee_number }}</code></p>
                @if ($mutation)
                    <p class="mt-2 text-sm break-words">{{ __('asn::asn.ui.current_placement') }}: {{ $current->project->name }} · {{ $current->site->name }} · <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($current->start_date) }} – {{ \App\Support\Locale\DateText::date($current->end_date) }}</span></p>
                @endif
            </x-ui.card>

            @if ($conflicts === [])
                <x-ui.alert variant="success">{{ __('asn::asn.ui.no_conflict') }}</x-ui.alert>
            @elseif ($conflicts !== null)
                <x-ui.alert :title="__('asn::asn.ui.conflicts')">
                    <ul class="list-disc pl-5">@foreach (collect($conflicts)->flatten() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </x-ui.alert>
            @endif

            @if (! $editable)
                <x-ui.alert variant="info">{{ __('asn::asn.errors.not_editable') }}</x-ui.alert>
            @elseif ($destinations->isEmpty() || $positions->isEmpty())
                <x-ui.alert variant="info">{{ $destinations->isEmpty() ? __('asn::asn.ui.no_slot') : __('asn::asn.ui.no_position') }}</x-ui.alert>
            @else
                <x-ui.card :title="__($mutation ? 'asn::asn.ui.step_destination' : 'asn::asn.ui.step_placement')">
                    <form method="POST" action="{{ $mutation ? route('asn.mutate', $current) : route('asn.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        @if ($mutation)<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($current->fresh()) }}">@endif
                        @unless ($mutation)<input type="hidden" name="employee_number" value="{{ $employee->employee_number }}">@endunless
                        <div class="sm:col-span-2">
                            <x-ui.select name="slot" :label="__('asn::asn.ui.destination')" :required="true" :placeholder="__('common.ui.choose')">
                                @foreach ($destinations as $key => $label)<option value="{{ $key }}" @selected($value('slot') === $key)>{{ $label }}</option>@endforeach
                            </x-ui.select>
                        </div>
                        <x-ui.select name="position_id" :label="__('asn::asn.ui.position')" :required="true" :placeholder="__('common.ui.choose')">
                            @foreach ($positions as $p)<option value="{{ $p->position_id }}" @selected((int) $value('position_id') === $p->position_id)>{{ $p->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="supervisor_email" type="email" :label="__('asn::asn.ui.supervisor_email')" :value="$value('supervisor_email')" :hint="__('asn::asn.ui.supervisor_hint')" />
                        <x-ui.input name="start_date" type="date" :label="__($mutation ? 'asn::asn.ui.effective_date' : 'asn::asn.ui.start_date')" :value="$value('start_date', \App\Support\Time\BusinessDate::today())" :required="true"
                                    :hint="$mutation ? __('asn::asn.ui.effective_hint') : null" />
                        <x-ui.input name="end_date" type="date" :label="__('asn::asn.ui.end_date')" :value="$value('end_date')" :required="true" />
                        <x-ui.select name="location_mode" :label="__('asn::asn.ui.location_mode')" :required="true">
                            @foreach (Assignment::LOCATION_MODES as $m)<option value="{{ $m }}" @selected($value('location_mode', 'site') === $m)>{{ __('asn::asn.location_mode.'.$m) }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="reason" :label="__('asn::asn.ui.reason')" :value="$value('reason')" :required="$mutation" />
                        @if ($canOverfill)
                            <div class="sm:col-span-2"><x-ui.input name="overfill_reason" :label="__('asn::asn.ui.overfill_reason')" :value="$value('overfill_reason')" :hint="__('asn::asn.ui.overfill_hint')" /></div>
                        @endif
                        <div class="flex flex-wrap gap-2 sm:col-span-2">
                            <x-ui.button type="submit" variant="secondary" icon="shield-check" formaction="{{ $mutation ? route('asn.mutate.check', $current) : route('asn.check') }}">{{ __('asn::asn.ui.check') }}</x-ui.button>
                            <x-ui.button type="submit" icon="check">{{ __($mutation ? 'asn::asn.ui.save_mutation' : 'asn::asn.ui.save') }}</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif
        @endif
    </div>
</x-layouts.management>
