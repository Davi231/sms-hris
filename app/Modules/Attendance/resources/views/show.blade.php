@php
    use App\Http\Controllers\Controller;
    use App\Modules\Attendance\Http\Controllers\FileController;
    use App\Support\Concurrency\RecordVersion;
    use App\Support\Locale\DateText;
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\URL;
    use Illuminate\Support\Str;
@endphp
<x-layouts.management :title="$record->employee->full_name" :description="$record->employee->employee_number.' · '.DateText::date($record->work_date)"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.title'), 'href' => route('att.index', ['from' => $record->work_date->toDateString(), 'to' => $record->work_date->toDateString()])], ['label' => $record->employee->full_name]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('att::att.ui.summary')">
                <div class="flex flex-wrap items-center gap-2">@include('att::status', ['status' => $status])@include('att::state', ['state' => $record->state])</div>
                <p class="mt-2 text-sm break-words">{{ $record->project->name }} · {{ $record->site->name }} · {{ $record->shift_code }}</p>
                <p class="mt-1 flex flex-wrap gap-2 text-sm">@include('att::times', ['record' => $record, 'shift' => null])</p>
                <p class="mt-1 text-sm text-muted">{{ __('att::att.ui.source.'.$record->source) }}@if ($late > 0) · {{ __('att::att.ui.late_by', ['minutes' => $late]) }}@endif @if ($worked !== null) · {{ __('att::att.ui.worked', ['minutes' => $worked]) }}@endif</p>
                @if ($record->exceptions !== [])<p class="mt-2 flex flex-wrap gap-2 text-sm font-semibold text-danger">@foreach ($record->exceptions as $code)<span>{{ __('att::att.exception.'.$code) }}</span>@endforeach</p>@endif
                @if ($record->reviewed_at)<p class="mt-2 text-sm text-muted break-words">{{ __('att::att.ui.reviewed_by', ['name' => $actors->get($record->reviewed_by, '–'), 'date' => DateText::dateTime($record->reviewed_at, $record->timezone)]) }}@if ($record->review_note) · {{ $record->review_note }}@endif</p>@endif
            </x-ui.card>
            <x-ui.card :title="__('att::att.ui.evidence')">
                @forelse ($record->events as $event)
                    <div class="border-b border-line py-3 text-sm last:border-0">
                        <p class="font-semibold">{{ __('att::att.type.'.$event->type) }} · <span class="tabular-nums">{{ DateText::dateTime($event->occurred_at, $record->timezone) }}</span></p>
                        <p class="text-muted">{{ __('att::att.ui.source.'.$event->source) }}@if ($event->location_result) · {{ __('att::att.location.'.$event->location_result) }}@endif @if ($event->distance_m !== null) · {{ __('att::att.ui.distance', ['distance' => $event->distance_m, 'radius' => $event->radius_m]) }}@endif @if ($event->accuracy_m !== null) · {{ __('att::att.ui.accuracy', ['meters' => $event->accuracy_m]) }}@endif</p>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @if ($event->latitude !== null)<x-ui.button :href="'https://www.openstreetmap.org/?mlat='.$event->latitude.'&mlon='.$event->longitude.'#map=17/'.$event->latitude.'/'.$event->longitude" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="map-pin">{{ __('att::att.ui.open_map') }}</x-ui.button>@endif
                            @if ($event->photo_path)<x-ui.button :href="URL::temporarySignedRoute('att.photo', now()->addMinutes(FileController::MINUTES), ['event' => $event->id])" target="_blank" rel="noopener noreferrer" variant="secondary" size="sm" icon="photo">{{ __('att::att.ui.view_photo') }}</x-ui.button>@endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('att::att.ui.no_events') }}</p>
                @endforelse
                <p class="mt-2 text-xs text-muted">{{ __('att::att.ui.privacy_note') }}</p>
            </x-ui.card>
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canReview)
                <x-ui.card :title="__('att::att.ui.review')">
                    <form method="POST" action="{{ route('att.review') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="records[{{ $record->id }}]" value="{{ RecordVersion::of($record->withoutRelations()) }}">
                        <x-ui.input name="note" :label="__('att::att.ui.review_note')" :hint="__('att::att.ui.review_note_hint')" />
                        <div class="flex flex-wrap gap-2">
                            @if ($record->state === 'complete')<x-ui.button type="submit" name="decision" value="validate" icon="check-circle">{{ __('att::att.ui.validate') }}</x-ui.button>@endif
                            <x-ui.button type="submit" name="decision" value="reject" variant="secondary" icon="x-circle">{{ __('att::att.ui.reject') }}</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card :title="__('att::att.ui.corrections')">
                @forelse ($corrections as $c)
                    <a class="flex min-h-11 flex-wrap items-center gap-2 text-sm text-royal underline" href="{{ route('att.corrections.show', $c) }}">{{ $c->number() }} @include('att::state', ['state' => $c->getAttribute('status')])</a>
                @empty
                    <p class="text-sm text-muted">{{ __('att::att.ui.corrections_empty') }}</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>
</x-layouts.management>
